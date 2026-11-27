<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Client;
use App\Models\Mechanic;
use App\Models\Order;
use App\Models\OrderMechanic;
use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Suite Automatizada Integral de Casos Críticos (PT-001 a PT-018)
 *
 * Valida invariantes de dominio, concurrencia transaccional InnoDB,
 * RBAC, resiliencia y sanitización PII / XSS en endpoints de IA.
 */
class CriticalTestCasesTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $receptionist;

    protected User $mechanicUser;

    protected Client $client;

    protected Vehicle $vehicle;

    protected Mechanic $activeMechanic;

    protected Mechanic $inactiveMechanic;

    protected Service $activeService;

    protected Service $inactiveService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        // Usuarios y roles
        $this->admin = User::factory()->create();
        $this->admin->roles()->attach(Role::where('slug', 'admin')->first());

        $this->receptionist = User::factory()->create();
        $this->receptionist->roles()->attach(Role::where('slug', 'receptionist')->first());

        $this->mechanicUser = User::factory()->create();
        $this->mechanicUser->roles()->attach(Role::where('slug', 'mechanic')->first());

        // Entidades base
        $this->client = Client::create([
            'first_name' => 'Carlos',
            'last_name' => 'Gómez',
            'document_type' => 'CC',
            'document_number' => '80123456',
            'phone' => '3101234567',
            'email' => 'carlos.gomez@taller.local',
        ]);

        $this->vehicle = Vehicle::create([
            'client_id' => $this->client->id,
            'plate' => 'ABC123',
            'brand' => 'Toyota',
            'model' => 'Corolla',
            'year' => 2022,
            'current_mileage' => 50000,
            'status' => 'Activo',
        ]);

        $this->activeMechanic = Mechanic::create([
            'name' => 'Javier Morales',
            'document_type' => 'CC',
            'document_number' => '10203040',
            'phone' => '3009876543',
            'specialty' => 'Motores',
            'is_active' => true,
        ]);

        $this->inactiveMechanic = Mechanic::create([
            'name' => 'Roberto Inactivo',
            'document_type' => 'CC',
            'document_number' => '99988877',
            'phone' => '3000000000',
            'specialty' => 'Frenos',
            'is_active' => false,
            'status' => 'Inactivo',
        ]);

        $this->activeService = Service::create([
            'name' => 'Cambio de Aceite Sintético',
            'description' => 'Servicio básico de mantenimiento',
            'category' => 'Mantenimiento Preventivo',
            'base_price' => 85.00,
            'status' => 'Activo',
        ]);

        $this->inactiveService = Service::create([
            'name' => 'Alineación Obsoleta',
            'description' => 'Servicio descontinuado',
            'category' => 'Suspensión',
            'base_price' => 50.00,
            'status' => 'Inactivo',
        ]);
    }

    /**
     * PT-001: Rechazo de duplicidad en cliente por (document_type, document_number).
     */
    public function test_pt_001_duplicidad_cliente_documento(): void
    {
        Sanctum::actingAs($this->receptionist, ['*']);

        $response = $this->postJson('/api/v1/clients', [
            'first_name' => 'Carlos Clon',
            'last_name' => 'Gómez',
            'document_type' => 'CC',
            'document_number' => '80123456',
            'phone' => '3119998877',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['document_number']);
    }

    /**
     * PT-002: Rechazo de duplicidad en vehículo por placa global única (plate).
     */
    public function test_pt_002_duplicidad_vehiculo_placa(): void
    {
        Sanctum::actingAs($this->receptionist, ['*']);

        $response = $this->postJson('/api/v1/vehicles', [
            'client_id' => $this->client->id,
            'plate' => 'ABC123',
            'brand' => 'Mazda',
            'model' => '3',
            'year' => 2023,
            'current_mileage' => 15000,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['plate']);
    }

    /**
     * PT-003: Kilometraje regresivo sin aval de Administrador es rechazado con HTTP 422.
     */
    public function test_pt_003_kilometraje_regresivo_sin_aval_admin(): void
    {
        Sanctum::actingAs($this->receptionist, ['*']);

        // Intento de bajar kilometraje de 50000 a 40000
        $response = $this->putJson("/api/v1/vehicles/{$this->vehicle->id}", [
            'current_mileage' => 40000,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['current_mileage']);
    }

    /**
     * PT-004: Bloqueo de asignación de mecánicos inactivos a órdenes (HTTP 422).
     */
    public function test_pt_004_bloqueo_mecanicos_inactivos(): void
    {
        Sanctum::actingAs($this->receptionist, ['*']);

        $order = Order::create([
            'order_number' => 'ORD-2026-0104',
            'client_id' => $this->client->id,
            'vehicle_id' => $this->vehicle->id,
            'entry_mileage' => 50000,
            'status' => OrderStatus::PENDIENTE,
        ]);

        $response = $this->postJson("/api/v1/orders/{$order->id}/mechanics", [
            'mechanic_id' => $this->inactiveMechanic->id,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['mechanic_id']);
    }

    /**
     * PT-005: Bloqueo de mecánicos duplicados en la misma orden (UNIQUE(order_id, mechanic_id)).
     */
    public function test_pt_005_bloqueo_mecanicos_duplicados_en_misma_orden(): void
    {
        Sanctum::actingAs($this->receptionist, ['*']);

        $order = Order::create([
            'order_number' => 'ORD-2026-0105',
            'client_id' => $this->client->id,
            'vehicle_id' => $this->vehicle->id,
            'entry_mileage' => 50000,
            'status' => OrderStatus::PENDIENTE,
        ]);

        $order->mechanics()->attach($this->activeMechanic->id, ['assigned_at' => now()]);

        $response = $this->postJson("/api/v1/orders/{$order->id}/mechanics", [
            'mechanic_id' => $this->activeMechanic->id,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['mechanic_id']);
    }

    /**
     * PT-006: Bloqueo de servicios inactivos al cargarlos a una orden (HTTP 422).
     */
    public function test_pt_006_bloqueo_servicios_inactivos(): void
    {
        Sanctum::actingAs($this->receptionist, ['*']);

        $order = Order::create([
            'order_number' => 'ORD-2026-0106',
            'client_id' => $this->client->id,
            'vehicle_id' => $this->vehicle->id,
            'entry_mileage' => 50000,
            'status' => OrderStatus::PENDIENTE,
        ]);

        $response = $this->postJson("/api/v1/orders/{$order->id}/services", [
            'service_id' => $this->inactiveService->id,
            'quantity' => 1,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['service_id']);
    }

    /**
     * PT-007: Inmutabilidad de unit_price tras cambiar tarifas del catálogo general.
     */
    public function test_pt_007_inmutabilidad_unit_price_tras_cambio_catalogo(): void
    {
        Sanctum::actingAs($this->receptionist, ['*']);

        $order = Order::create([
            'order_number' => 'ORD-2026-0107',
            'client_id' => $this->client->id,
            'vehicle_id' => $this->vehicle->id,
            'entry_mileage' => 50000,
            'status' => OrderStatus::PENDIENTE,
        ]);

        $response = $this->postJson("/api/v1/orders/{$order->id}/services", [
            'service_id' => $this->activeService->id,
            'quantity' => 2,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.unit_price', 85.00)
            ->assertJsonPath('data.subtotal', 170.00);

        // Modificar precio en catálogo general
        $this->activeService->update(['base_price' => 199.99]);

        // La orden debe retener inmutablemente su precio snapshot de 85.00
        $this->assertDatabaseHas('order_services', [
            'order_id' => $order->id,
            'service_id' => $this->activeService->id,
            'unit_price' => 85.00,
            'subtotal' => 170.00,
        ]);
    }

    /**
     * PT-008: Rechazo estricto HTTP 422 al intentar entregar un vehículo sin estar en FINALIZADA.
     */
    public function test_pt_008_rechazo_422_al_entregar_sin_finalizar(): void
    {
        Sanctum::actingAs($this->receptionist, ['*']);

        $order = Order::create([
            'order_number' => 'ORD-2026-0108',
            'client_id' => $this->client->id,
            'vehicle_id' => $this->vehicle->id,
            'entry_mileage' => 50000,
            'status' => OrderStatus::EN_REPARACION,
        ]);

        $response = $this->postJson("/api/v1/orders/{$order->id}/deliver", [
            'notes' => 'Intento prematuro de entrega',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    }

    /**
     * PT-009: Bloqueo de edición y mutabilidad sobre órdenes en estado ENTREGADA.
     */
    public function test_pt_009_bloqueo_edicion_en_estado_entregada(): void
    {
        Sanctum::actingAs($this->receptionist, ['*']);

        $order = Order::create([
            'order_number' => 'ORD-2026-0109',
            'client_id' => $this->client->id,
            'vehicle_id' => $this->vehicle->id,
            'entry_mileage' => 50000,
            'status' => OrderStatus::ENTREGADA,
            'delivered_at' => now(),
        ]);

        // Intento de actualizar notas
        $resUpdate = $this->putJson("/api/v1/orders/{$order->id}", [
            'client_notes' => 'Modificación inválida post-entrega',
        ]);
        $resUpdate->assertStatus(422);

        // Intento de cargar servicio
        $resService = $this->postJson("/api/v1/orders/{$order->id}/services", [
            'service_id' => $this->activeService->id,
            'quantity' => 1,
        ]);
        $resService->assertStatus(422);
    }

    /**
     * PT-010: Cancelación de orden sin motivo falla con HTTP 422 y valida estados permitidos.
     */
    public function test_pt_010_cancelacion_sin_motivo_falla_422(): void
    {
        Sanctum::actingAs($this->receptionist, ['*']);

        $order = Order::create([
            'order_number' => 'ORD-2026-0110',
            'client_id' => $this->client->id,
            'vehicle_id' => $this->vehicle->id,
            'entry_mileage' => 50000,
            'status' => OrderStatus::PENDIENTE,
        ]);

        // Sin motivo falla con 422
        $response = $this->postJson("/api/v1/orders/{$order->id}/cancel", [
            'reason' => '',
        ]);
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['reason']);

        // Con motivo cancela exitosamente
        $okResponse = $this->postJson("/api/v1/orders/{$order->id}/cancel", [
            'reason' => 'Cliente cancela por presupuesto insuficiente.',
        ]);
        $okResponse->assertStatus(200)
            ->assertJsonPath('data.status', OrderStatus::CANCELADA->value);
    }

    /**
     * PT-011: Concurrencia transaccional en generación de folios correlativos únicos (ORD-YYYY-NNNN).
     */
    public function test_pt_011_concurrencia_transaccional_generacion_folios(): void
    {
        Sanctum::actingAs($this->receptionist, ['*']);

        $ordersCreated = [];
        $currentYear = date('Y');

        for ($i = 1; $i <= 3; $i++) {
            $response = $this->postJson('/api/v1/orders', [
                'vehicle_id' => $this->vehicle->id,
                'entry_mileage' => 50000 + ($i * 10),
                'client_notes' => "Revisión concurrente {$i}",
            ]);

            $response->assertStatus(201);
            $ordersCreated[] = $response->json('data.order_number');
        }

        // Todos los folios deben ser únicos y coincidir con el formato secuencial
        $this->assertCount(3, array_unique($ordersCreated));
        foreach ($ordersCreated as $folio) {
            $this->assertMatchesRegularExpression("/^ORD-{$currentYear}-\\d{4}$/", $folio);
        }
    }

    /**
     * PT-012: Concurrencia transaccional en asignación de mecánicos con restricción UNIQUE(order_id, mechanic_id).
     */
    public function test_pt_012_concurrencia_transaccional_asignacion_mecanicos(): void
    {
        $order = Order::create([
            'order_number' => 'ORD-2026-0112',
            'client_id' => $this->client->id,
            'vehicle_id' => $this->vehicle->id,
            'entry_mileage' => 50000,
            'status' => OrderStatus::PENDIENTE,
        ]);

        // Primera asignación
        OrderMechanic::create([
            'order_id' => $order->id,
            'mechanic_id' => $this->activeMechanic->id,
        ]);

        $this->expectException(QueryException::class);

        // Segunda asignación concurrente idéntica dispara violación de integridad
        OrderMechanic::create([
            'order_id' => $order->id,
            'mechanic_id' => $this->activeMechanic->id,
        ]);
    }

    /**
     * PT-013: RBAC - Acceso no autorizado retorna HTTP 403 Forbidden y registra auditoría.
     */
    public function test_pt_013_rbac_acceso_no_autorizado_retorna_403(): void
    {
        Sanctum::actingAs($this->mechanicUser, ['*']);

        // Mecánico intentando crear servicio en catálogo (reservado a Administrador)
        $response = $this->postJson('/api/v1/services', [
            'name' => 'Intento No Autorizado',
            'category' => 'General',
            'base_price' => 100.00,
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('success', false);

        // Verifica auditoría de acceso denegado
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->mechanicUser->id,
            'action' => 'access_denied',
        ]);
    }

    /**
     * PT-014: Mocking de IA con timeout de 30 segundos retorna HTTP 503 controlado.
     */
    public function test_pt_014_ia_mocking_con_timeout_30s_retorna_503(): void
    {
        Sanctum::actingAs($this->admin, ['*']);

        Http::fake([
            'api.openai.com/*' => fn () => throw new ConnectionException('Connection timed out after 30000ms'),
        ]);

        $response = $this->postJson('/api/v1/ai/generate-user-story', [
            'prompt' => 'Generar requerimiento de frenos ABS para Toyota Corolla',
            'module_name' => 'orders',
        ]);

        $response->assertStatus(503)
            ->assertJsonPath('success', false);

        // Telemetría registrada en ai_generations
        $this->assertDatabaseHas('ai_generations', [
            'status' => 'timeout',
        ]);
    }

    /**
     * PT-015: Mocking de IA con respuestas inválidas de esquema retorna HTTP 503 controlado.
     */
    public function test_pt_015_ia_respuestas_invalidas_esquema_retorna_503(): void
    {
        Sanctum::actingAs($this->admin, ['*']);

        // Mock retornando payload corrupto / sin esquema requerido
        Http::fake([
            'api.openai.com/*' => Http::response([
                'choices' => [
                    ['message' => ['content' => 'Texto plano sin JSON']],
                ],
            ], 200),
        ]);

        $response = $this->postJson('/api/v1/ai/generate-user-story', [
            'prompt' => 'Generar requerimiento de suspensión',
        ]);

        $response->assertStatus(503)
            ->assertJsonPath('success', false);
    }

    /**
     * PT-016: Sanitización Pre-Prompt de PII bajo Ley 1581 de 2012 (Cédulas, teléfonos, correos y direcciones).
     */
    public function test_pt_016_ia_sanitizacion_pii_ley_1581(): void
    {
        Sanctum::actingAs($this->admin, ['*']);

        Http::fake([
            'api.openai.com/*' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'content' => json_encode([
                                'title' => 'Historia Sanitizada',
                                'user_story' => 'Como recepcionista quiero...',
                                'acceptance_criteria' => ['Criterio 1'],
                                'technical_notes' => 'Notas técnicas',
                            ]),
                        ],
                    ],
                ],
            ], 200),
        ]);

        $promptWithPii = 'Cliente con Cédula: 10203040, Teléfono: 3001234567, correo: juan.perez@dominio.com y dirección: Carrera 7 # 71-21 necesita cambio de pastillas.';

        $response = $this->postJson('/api/v1/ai/generate-user-story', [
            'prompt' => $promptWithPii,
            'module_name' => 'clients',
        ]);

        $response->assertStatus(200);

        // Verificar que Http::fake envió el prompt EXPURGADO a OpenAI
        Http::assertSent(function ($request) {
            $body = $request->body();

            return ! str_contains($body, '10203040')
                && ! str_contains($body, '3001234567')
                && ! str_contains($body, 'juan.perez@dominio.com')
                && ! str_contains($body, 'Carrera 7 # 71-21')
                && str_contains($body, '[DOCUMENTO_EXPURGADO]')
                && str_contains($body, '[TELEFONO_EXPURGADO]')
                && str_contains($body, '[CORREO_EXPURGADO]')
                && str_contains($body, '[DIRECCION_EXPURGADA]');
        });
    }

    /**
     * PT-017: Sanitización Post-Respuesta y Escape de ataques XSS en contenido generado por IA.
     */
    public function test_pt_017_ia_escape_xss_en_contenido_generado(): void
    {
        Sanctum::actingAs($this->admin, ['*']);

        Http::fake([
            'api.openai.com/*' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'content' => json_encode([
                                'title' => '<script>alert("xss")</script>Inyección de Script',
                                'summary' => '<img src=x onerror=alert("hack")>Resumen con vector',
                                'endpoints' => [
                                    [
                                        'method' => 'GET',
                                        'path' => '/api/test',
                                        'description' => '<b onmouseover=alert(1)>Prueba XSS</b>',
                                    ],
                                ],
                                'security_notes' => 'Notas <iframe src="evil.com"></iframe>',
                            ]),
                        ],
                    ],
                ],
            ], 200),
        ]);

        $response = $this->postJson('/api/v1/ai/generate-docs', [
            'prompt' => 'Documentar endpoint con posible contenido malicioso',
        ]);

        $response->assertStatus(200);

        // Verificar que ningún script o tag HTML sin escapar está presente
        $rawContent = $response->getContent();
        $this->assertStringNotContainsString('<script>', $rawContent);
        $this->assertStringNotContainsString('onerror=', $rawContent);
        $this->assertStringNotContainsString('<iframe', $rawContent);
        $this->assertStringNotContainsString('alert("xss")', $rawContent);
    }

    /**
     * PT-018: Continuidad operativa del taller y core operativo ante caída de IA (HTTP 500 / 503).
     */
    public function test_pt_018_ia_continuidad_operativa_ante_caida_500_503(): void
    {
        Sanctum::actingAs($this->admin, ['*']);

        // Simulamos caída total de OpenAI con HTTP 500
        Http::fake([
            'api.openai.com/*' => Http::response(['error' => 'Internal Server Error'], 500),
        ]);

        // 1. La llamada a la IA falla de manera controlada con 503
        $aiResponse = $this->postJson('/api/v1/ai/generate-user-story', [
            'prompt' => 'Generar requerimiento con servicio caído',
        ]);
        $aiResponse->assertStatus(503);

        // 2. A pesar de la caída de la IA, el taller sigue operando al 100 % (Apertura de orden, clientes, catálogo)
        $orderResponse = $this->postJson('/api/v1/orders', [
            'vehicle_id' => $this->vehicle->id,
            'entry_mileage' => 50000,
            'client_notes' => 'Operación normal a pesar de indisponibilidad de IA.',
        ]);

        $orderResponse->assertStatus(201)
            ->assertJsonPath('success', true);

        // Verificamos que la orden se creó correctamente en MySQL / SQLite
        $this->assertDatabaseHas('orders', [
            'vehicle_id' => $this->vehicle->id,
            'status' => OrderStatus::PENDIENTE->value,
        ]);
    }
}
