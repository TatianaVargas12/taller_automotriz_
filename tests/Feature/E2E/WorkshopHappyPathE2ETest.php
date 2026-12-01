<?php

declare(strict_types=1);

namespace Tests\Feature\E2E;

use App\Enums\OrderStatus;
use App\Models\Mechanic;
use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Suite E2E (Extremo a Extremo) - Flujo Operativo Completo de 8 Pasos & Salud Cloud.
 */
class WorkshopHappyPathE2ETest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_complete_8_step_workshop_operational_happy_path(): void
    {
        // Preparación de usuarios por rol con credenciales reales
        $admin = User::factory()->create([
            'email' => 'admin.e2e@autotaller.pro',
            'password' => Hash::make('AdminPass2026!*'),
            'status' => 'Activo',
        ]);
        $admin->roles()->attach(Role::where('slug', 'admin')->first());

        $receptionist = User::factory()->create([
            'email' => 'recepcion.e2e@autotaller.pro',
            'password' => Hash::make('RecepPass2026!*'),
            'status' => 'Activo',
        ]);
        $receptionist->roles()->attach(Role::where('slug', 'receptionist')->first());

        $mechanicUser = User::factory()->create([
            'email' => 'mecanico.e2e@autotaller.pro',
            'password' => Hash::make('MecaPass2026!*'),
            'status' => 'Activo',
        ]);
        $mechanicUser->roles()->attach(Role::where('slug', 'mechanic')->first());

        $mechanic = Mechanic::create([
            'user_id' => $mechanicUser->id,
            'document_type' => 'CC',
            'document_number' => '1090807060',
            'name' => 'Carlos Méndez E2E',
            'specialty' => 'Diagnóstico Electrónico',
            'phone' => '+573001112233',
            'is_active' => true,
        ]);

        $service = Service::create([
            'name' => 'Diagnóstico Computarizado OBD-II',
            'category' => 'Diagnóstico',
            'description' => 'Escaneo completo de módulos electrónicos',
            'base_price' => 150000.00,
            'estimated_minutes' => 60,
            'status' => 'Activo',
        ]);

        // ---------------------------------------------------------------------
        // PASO 1: Autenticación centralizada (/api/v1/auth/login) y perfil RBAC
        // ---------------------------------------------------------------------
        $recepLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'recepcion.e2e@autotaller.pro',
            'password' => 'RecepPass2026!*',
            'device_name' => 'e2e-reception',
        ]);
        $recepLogin->assertOk()->assertJsonPath('success', true);
        $recepToken = $recepLogin->json('data.token');
        $this->assertNotEmpty($recepToken);

        $this->withToken($recepToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'recepcion.e2e@autotaller.pro');

        // ---------------------------------------------------------------------
        // PASO 2: Búsqueda y registro de cliente validando obligatoriedad y unicidad
        // ---------------------------------------------------------------------
        $clientRes = $this->withToken($recepToken)->postJson('/api/v1/clients', [
            'document_type' => 'CC',
            'document_number' => '80123456',
            'first_name' => 'Andrea',
            'last_name' => 'Gómez',
            'email' => 'andrea.gomez@gmail.com',
            'phone' => '+573109876543',
            'address' => 'Calle 100 #15-20',
            'client_type' => 'Particular',
        ]);
        $clientRes->assertCreated()->assertJsonPath('success', true);
        $clientId = $clientRes->json('data.id');

        // Verificar búsqueda del cliente recién creado
        $this->withToken($recepToken)
            ->getJson('/api/v1/clients?search=80123456')
            ->assertOk()
            ->assertJsonFragment(['document_number' => '80123456']);

        // ---------------------------------------------------------------------
        // PASO 3: Registro de vehículo vinculado al cliente activo
        // ---------------------------------------------------------------------
        $vehicleRes = $this->withToken($recepToken)->postJson('/api/v1/vehicles', [
            'client_id' => $clientId,
            'plate' => 'E2E-900',
            'brand' => 'Mazda',
            'model' => 'CX-5',
            'year' => 2023,
            'color' => 'Rojo Diamante',
            'current_mileage' => 24500,
        ]);
        $vehicleRes->assertCreated()->assertJsonPath('data.plate', 'E2E-900');
        $vehicleId = $vehicleRes->json('data.id');

        // ---------------------------------------------------------------------
        // PASO 4: Apertura atómica de orden de servicio (ORD-YYYY-NNNN, PENDIENTE)
        // ---------------------------------------------------------------------
        $orderRes = $this->withToken($recepToken)->postJson('/api/v1/orders', [
            'vehicle_id' => $vehicleId,
            'client_id' => $clientId,
            'entry_mileage' => 24600,
            'reported_issue' => 'Testigo Check Engine encendido en tablero.',
        ]);
        $orderRes->assertCreated()
            ->assertJsonPath('data.status', OrderStatus::PENDIENTE->value);

        $orderId = $orderRes->json('data.id');
        $orderNumber = $orderRes->json('data.order_number');
        $this->assertMatchesRegularExpression('/^ORD-\d{4}-\d{4}$/', $orderNumber);

        // ---------------------------------------------------------------------
        // PASO 5: Asignación de mecánico activo + servicio con snapshot de precio
        // ---------------------------------------------------------------------
        $this->withToken($recepToken)
            ->postJson("/api/v1/orders/{$orderId}/mechanics", [
                'mechanic_id' => $mechanic->id,
            ])
            ->assertOk();

        $addServiceRes = $this->withToken($recepToken)
            ->postJson("/api/v1/orders/{$orderId}/services", [
                'service_id' => $service->id,
                'quantity' => 2,
            ])
            ->assertCreated();
        $this->assertEquals(300000.0, (float) $addServiceRes->json('data.subtotal'));

        // Cambio de precio en catálogo no debe afectar snapshot histórico
        $service->update(['base_price' => 220000.00]);

        $this->withToken($recepToken)
            ->postJson("/api/v1/orders/{$orderId}/transition", [
                'status' => OrderStatus::EN_DIAGNOSTICO->value,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::EN_DIAGNOSTICO->value);

        $this->withToken($recepToken)
            ->postJson("/api/v1/orders/{$orderId}/transition", [
                'status' => OrderStatus::EN_REPARACION->value,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::EN_REPARACION->value);

        // ---------------------------------------------------------------------
        // PASO 6: Mecánico asignado registra diagnóstico y flujo de aprobación
        // ---------------------------------------------------------------------
        $mechLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'mecanico.e2e@autotaller.pro',
            'password' => 'MecaPass2026!*',
            'device_name' => 'e2e-mechanic',
        ]);
        $mechLogin->assertOk();
        $mechToken = $mechLogin->json('data.token');

        $this->withToken($mechToken)
            ->putJson("/api/v1/orders/{$orderId}", [
                'preliminary_diagnosis' => 'Falla en sensor de oxígeno banco 1; reemplazado y calibrado.',
            ])
            ->assertOk();

        $this->withToken($mechToken)
            ->postJson("/api/v1/orders/{$orderId}/transition", [
                'status' => OrderStatus::EN_ESPERA_APROBACION->value,
                'reason' => 'Esperando confirmación de cliente para sensor OEM',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::EN_ESPERA_APROBACION->value);

        $this->withToken($mechToken)
            ->postJson("/api/v1/orders/{$orderId}/transition", [
                'status' => OrderStatus::EN_REPARACION->value,
            ])
            ->assertOk();

        // ---------------------------------------------------------------------
        // PASO 7: Cierre técnico pasando a FINALIZADA
        // ---------------------------------------------------------------------
        $this->withToken($mechToken)
            ->postJson("/api/v1/orders/{$orderId}/transition", [
                'status' => OrderStatus::FINALIZADA->value,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::FINALIZADA->value);

        // ---------------------------------------------------------------------
        // PASO 8: Confirmación administrativa de entrega (ENTREGADA + Solo Lectura)
        // ---------------------------------------------------------------------
        $adminLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin.e2e@autotaller.pro',
            'password' => 'AdminPass2026!*',
            'device_name' => 'e2e-admin',
        ]);
        $adminLogin->assertOk();
        $adminToken = $adminLogin->json('data.token');

        $deliverRes = $this->withToken($adminToken)
            ->postJson("/api/v1/orders/{$orderId}/deliver", [
                'notes' => 'Vehículo entregado al propietario con pruebas satisfactorias.',
            ]);
        $deliverRes->assertOk()
            ->assertJsonPath('data.status', OrderStatus::ENTREGADA->value);
        $this->assertNotNull($deliverRes->json('data.delivered_at'));

        // Verificar inmutabilidad de tarifa snapshot y bloqueo estricto de solo lectura
        $orderShowRes = $this->withToken($adminToken)
            ->getJson("/api/v1/orders/{$orderId}")
            ->assertOk();
        $this->assertEquals(300000.0, (float) $orderShowRes->json('data.total'));

        $this->withToken($adminToken)
            ->putJson("/api/v1/orders/{$orderId}", [
                'preliminary_diagnosis' => 'Intento de alteración post-entrega',
            ])
            ->assertStatus(422);
    }

    public function test_health_endpoints_and_ai_rate_limit_resilience(): void
    {
        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'healthy')
            ->assertJsonPath('services.database.status', 'ok')
            ->assertJsonPath('services.storage.status', 'ok');

        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'healthy');

        // Simular HTTP 429 Too Many Requests desde OpenAI
        Http::fake([
            'https://api.openai.com/*' => Http::response(['error' => 'Rate limit exceeded'], 429),
        ]);

        $admin = User::factory()->create(['status' => 'Activo']);
        $admin->roles()->attach(Role::where('slug', 'admin')->first());

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/ai/generate-user-story', [
                'prompt' => 'Generar historia para recepción de vehículos',
            ])
            ->assertStatus(503)
            ->assertJsonPath('success', false);
    }
}
