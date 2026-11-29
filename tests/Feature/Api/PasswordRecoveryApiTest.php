<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Mail\PasswordResetCodeMail;
use App\Models\Mechanic;
use App\Models\User;
use App\Services\Notifications\Contracts\SmsNotificationServiceInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class PasswordRecoveryApiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test: Recuperación de usuario retorna mensaje neutro exista o no la cuenta.
     */
    public function test_username_recovery_returns_neutral_response(): void
    {
        $response = $this->postJson('/api/v1/auth/recovery/username', [
            'channel' => 'email',
            'identifier' => 'inexistente@taller.local',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Si los datos corresponden a una cuenta registrada, te hemos enviado tu nombre de usuario al canal indicado.',
            ]);
    }

    /**
     * Test: Validación de formato incorrecto de correo en recuperación de usuario.
     */
    public function test_username_recovery_validates_email_format(): void
    {
        $response = $this->postJson('/api/v1/auth/recovery/username', [
            'channel' => 'email',
            'identifier' => 'correo-invalido-sin-arroba',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['identifier']);
    }

    /**
     * Test: Solicitud de código de reseteo SMS no guarda código en texto plano.
     */
    public function test_password_reset_code_is_hashed_and_not_stored_in_plain_text(): void
    {
        $user = User::factory()->create([
            'email' => 'mecanico@taller.local',
            'status' => 'active',
        ]);

        Mechanic::create([
            'user_id' => $user->id,
            'name' => 'Mario Castaño',
            'document_type' => 'CC',
            'document_number' => '99887766',
            'phone' => '+34 612 000 111',
            'status' => 'Activo',
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/auth/recovery/password/request', [
            'channel' => 'phone',
            'identifier' => '+34 612 000 111',
        ]);

        $response->assertStatus(200);

        // Verificar que el token almacenado es un hash SHA-256 de 64 caracteres
        $record = DB::table('password_reset_tokens')->where('identifier', '+34 612 000 111')->first();
        $this->assertNotNull($record);
        $this->assertEquals(64, strlen($record->token));
        $this->assertFalse(is_numeric($record->token), 'El token no debe ser el código numérico en texto plano');
    }

    /**
     * Test: Verificación de código rechaza entradas inválidas.
     */
    public function test_verification_rejects_invalid_code(): void
    {
        $response = $this->postJson('/api/v1/auth/recovery/password/verify-code', [
            'identifier' => 'admin@taller.local',
            'code' => '000000',
        ]);

        $response->assertStatus(422);
    }

    /**
     * Test: Envío efectivo de correo con el código correcto al usuario existente.
     */
    public function test_password_reset_sends_email_with_correct_code_when_user_exists(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'carlos.mecanica@taller.local',
            'name' => 'Carlos Mecánico',
            'status' => 'active',
        ]);

        $response = $this->postJson('/api/v1/auth/recovery/password/request', [
            'channel' => 'email',
            'identifier' => 'carlos.mecanica@taller.local',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Si los datos corresponden a una cuenta registrada, hemos enviado las instrucciones de restablecimiento al canal indicado.',
            ]);

        // Asegurar que la respuesta de la API NO expone el código en texto plano
        $this->assertNull($response->json('data.code_or_token'));
        $this->assertNull($response->json('data.code'));

        // Verificar que se envió el correo con el destinatario y código numérico correcto
        Mail::assertSent(PasswordResetCodeMail::class, function (PasswordResetCodeMail $mail) use ($user) {
            $hasRecipient = $mail->hasTo('carlos.mecanica@taller.local');
            $hasValidCode = strlen($mail->code) === 6 && is_numeric($mail->code);
            $hasName = $mail->recipientName === $user->name;

            // Comprobar que el hash guardado en base de datos corresponde al código del correo
            $record = DB::table('password_reset_tokens')->where('identifier', 'carlos.mecanica@taller.local')->first();
            $matchesDb = $record && hash_equals($record->token, hash('sha256', $mail->code));

            return $hasRecipient && $hasValidCode && $hasName && $matchesDb;
        });
    }

    /**
     * Test: Política anti-enumeración - No envía correo para cuenta inexistente y retorna respuesta idéntica.
     */
    public function test_password_reset_does_not_send_email_when_user_does_not_exist(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/v1/auth/recovery/password/request', [
            'channel' => 'email',
            'identifier' => 'usuario.no.existe@taller.local',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Si los datos corresponden a una cuenta registrada, hemos enviado las instrucciones de restablecimiento al canal indicado.',
            ]);

        Mail::assertNothingSent();
        $this->assertDatabaseMissing('password_reset_tokens', [
            'identifier' => 'usuario.no.existe@taller.local',
        ]);
    }

    /**
     * Test: Envío efectivo por SMS llamando al servicio de mensajería con destinatario y código correctos.
     */
    public function test_password_reset_sends_sms_with_correct_code_and_phone(): void
    {
        $user = User::factory()->create([
            'email' => 'tecnico.sms@taller.local',
            'name' => 'Técnico SMS',
            'status' => 'active',
        ]);

        Mechanic::create([
            'user_id' => $user->id,
            'name' => 'Técnico SMS',
            'document_type' => 'CC',
            'document_number' => '44556677',
            'phone' => '+34 612 888 999',
            'status' => 'Activo',
            'is_active' => true,
        ]);

        $capturedCode = null;
        $mockSms = Mockery::mock(SmsNotificationServiceInterface::class);
        $mockSms->shouldReceive('sendPasswordResetCode')
            ->once()
            ->with('+34 612 888 999', Mockery::type('string'), 15)
            ->andReturnUsing(function ($phone, $code) use (&$capturedCode) {
                $capturedCode = $code;

                return true;
            });

        $this->app->instance(SmsNotificationServiceInterface::class, $mockSms);

        $response = $this->postJson('/api/v1/auth/recovery/password/request', [
            'channel' => 'phone',
            'identifier' => '+34 612 888 999',
        ]);

        $response->assertStatus(200);
        $this->assertNotNull($capturedCode);
        $this->assertEquals(6, strlen($capturedCode));

        // Verificar consistencia del hash en la base de datos
        $record = DB::table('password_reset_tokens')->where('identifier', '+34 612 888 999')->first();
        $this->assertNotNull($record);
        $this->assertTrue(hash_equals($record->token, hash('sha256', $capturedCode)));
    }

    /**
     * Test: Throttling / Cooldown - Bloquea reenvíos inmediatos con mensaje de espera.
     */
    public function test_resend_cooldown_throttles_rapid_requests(): void
    {
        User::factory()->create([
            'email' => 'cooldown@taller.local',
            'status' => 'active',
        ]);

        // Primera solicitud exitosa
        $first = $this->postJson('/api/v1/auth/recovery/password/request', [
            'channel' => 'email',
            'identifier' => 'cooldown@taller.local',
        ]);
        $first->assertStatus(200);

        // Segunda solicitud inmediata dentro de los 60s debe ser bloqueada por rate limiter
        $second = $this->postJson('/api/v1/auth/recovery/password/request', [
            'channel' => 'email',
            'identifier' => 'cooldown@taller.local',
        ]);

        $second->assertStatus(429)
            ->assertJsonStructure(['success', 'message']);
        $this->assertStringContainsString('esperar', strtolower($second->json('message')));
    }

    /**
     * Test: Flujo completo de verificación, un solo uso e invalidación inmediata tras cambio de clave.
     */
    public function test_code_is_single_use_and_invalidated_after_successful_reset(): void
    {
        $user = User::factory()->create([
            'email' => 'completo@taller.local',
            'password' => Hash::make('ClaveAnterior2025!'),
            'status' => 'active',
        ]);

        $code = '654321';
        $hashedToken = hash('sha256', $code);

        DB::table('password_reset_tokens')->insert([
            'identifier' => 'completo@taller.local',
            'token' => $hashedToken,
            'channel' => 'email',
            'type' => 'password',
            'attempts' => 0,
            'expires_at' => now()->addMinutes(15),
            'created_at' => now(),
        ]);

        // 1. Verificar el código correcto
        $verifyRes = $this->postJson('/api/v1/auth/recovery/password/verify-code', [
            'identifier' => 'completo@taller.local',
            'code' => $code,
        ]);

        $verifyRes->assertStatus(200)
            ->assertJsonStructure(['data' => ['reset_token']]);

        $resetToken = $verifyRes->json('data.reset_token');

        // 2. Restablecer la nueva contraseña con el token de sesión emitido
        $resetRes = $this->postJson('/api/v1/auth/recovery/password/reset', [
            'identifier' => 'completo@taller.local',
            'reset_token' => $resetToken,
            'password' => 'NuevaClaveSegura2026!*',
            'password_confirmation' => 'NuevaClaveSegura2026!*',
        ]);

        $resetRes->assertStatus(200);

        // 3. Comprobar que la contraseña se actualizó
        $user->refresh();
        $this->assertTrue(Hash::check('NuevaClaveSegura2026!*', $user->password));

        // 4. Intentar reutilizar el mismo token de restablecimiento debe fallar (un solo uso)
        $reuseRes = $this->postJson('/api/v1/auth/recovery/password/reset', [
            'identifier' => 'completo@taller.local',
            'reset_token' => $resetToken,
            'password' => 'OtraClaveHack2026!*',
            'password_confirmation' => 'OtraClaveHack2026!*',
        ]);

        $reuseRes->assertStatus(422);

        // El registro fue borrado de la base de datos
        $this->assertDatabaseMissing('password_reset_tokens', [
            'identifier' => 'completo@taller.local',
        ]);
    }

    /**
     * Test: Limitación de intentos fallidos invalida el código de seguridad.
     */
    public function test_code_verification_limits_attempts(): void
    {
        $code = '112233';
        DB::table('password_reset_tokens')->insert([
            'identifier' => 'intentos@taller.local',
            'token' => hash('sha256', $code),
            'channel' => 'email',
            'type' => 'password',
            'attempts' => 4, // Ya consumió 4 intentos
            'expires_at' => now()->addMinutes(15),
            'created_at' => now(),
        ]);

        // Intento 5 fallido debe invalidar y eliminar el token
        $response = $this->postJson('/api/v1/auth/recovery/password/verify-code', [
            'identifier' => 'intentos@taller.local',
            'code' => '999999',
        ]);

        $response->assertStatus(422)
            ->assertJsonFragment(['success' => false]);

        $this->assertDatabaseMissing('password_reset_tokens', [
            'identifier' => 'intentos@taller.local',
        ]);
    }
}
