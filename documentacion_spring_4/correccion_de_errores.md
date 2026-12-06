# Corrección de Errores (Bug Fixing & Hardening) — Sprint 4

Registro técnico de diagnóstico, defectos detectados y endurecimiento (*hardening*) aplicados durante el cierre del Sprint 4, preservando intacta la identidad visual del frontend.

---

## 1. Diagnóstico Inicial Ejecutado
- **Sintaxis PHP (`php -l`):** Verificación sobre `app/`, `bootstrap/`, `routes/`, `config/` y `tests/` → **0 errores de sintaxis**.
- **Estándar de Código (`vendor/bin/pint --test`):** Cumplimiento PSR-12 → **`passed`**.
- **Logs Estructurados (`storage/logs/laravel.log`):** Revisión de trazas de pruebas de notificaciones Email/SMS (`DRIVER=log`), timeouts simulados de OpenAI (`30000ms`) y respuestas HTTP `500` controladas.

---

## 2. Defectos Detectados y Correcciones Aplicadas

### A. Falso Rechazo de Login con Dominios Internos (`LoginRequest`)
- **Archivo afectado:** `app/Http/Requests/Auth/LoginRequest.php`
- **Causa raíz:** La regla `'email' => ['required', 'string', 'email:rfc,dns']` realizaba validación DNS en cada intento de inicio de sesión, rechazando con HTTP `422` cuentas válidas con dominios locales o internos (como `admin@taller.local` sembrado por `AdminUserSeeder` o cuentas en entornos sin resolución DNS externa).
- **Solución:** Se ajustó la regla de autenticación a `'email:rfc'`, manteniendo `'email:rfc,dns'` únicamente en el registro de clientes externos (`StoreClientRequest`).

### B. Ausencia de Ruta Directa `GET /health` para Balanceadores PaaS
- **Archivo afectado:** `routes/web.php`
- **Causa raíz:** El endpoint de salud existía únicamente en `/api/v1/health`, mientras que plataformas PaaS como Railway y Render sondean por defecto `/health` en la raíz del servicio.
- **Solución:** Se expuso `Route::get('/health', [HealthController::class, 'check'])->name('health');` en `routes/web.php`, verificando `DB::select('SELECT 1')` y escritura en `storage/framework`, retornando HTTP `200` (`healthy`) o HTTP `503` (`degraded`).

### C. Configuración de Reverse Proxy HTTPS y Bloqueo de Telescope en Producción
- **Archivos afectados:** `bootstrap/app.php` y `app/Providers/AppServiceProvider.php`
- **Causa raíz:** Sin proxies confiables ni esquema HTTPS forzado, Laravel detrás de un balanceador PaaS con terminación TLS puede generar enlaces con esquema `http://`. Además, debía garantizarse que Telescope no registre trazas fuera de entorno `local`.
- **Solución:**
  - Se configuró `$middleware->trustProxies(at: '*')` en `bootstrap/app.php`.
  - Se agregó `URL::forceScheme('https')` en `AppServiceProvider::boot()` cuando `APP_ENV=production` o `APP_URL` inicia con `https://`.
  - Se añadió guardia en `AppServiceProvider::register()` para detener cualquier grabación de `Laravel\Telescope\Telescope` cuando `! $this->app->environment('local')`.

### D. Tolerancia en Pruebas de Rate Limit IA (HTTP 429)
- **Archivo verificado:** `app/Services/Ai/Adapters/OpenAiAdapter.php` y `tests/Feature/E2E/WorkshopHappyPathE2ETest.php`
- **Verificación:** Se comprobó que respuestas HTTP `429` desde OpenAI disparan `AiServiceUnavailableException` capturada por `AiController`, retornando HTTP `503` controlado sin afectar la operación del taller.

---

## 3. Verificación Posterior a las Correcciones
- `php -l` sobre todos los archivos PHP: **0 errores**.
- `vendor/bin/pint --test`: **`passed`**.
- `php artisan test`: **90 passed (500 assertions)**.
