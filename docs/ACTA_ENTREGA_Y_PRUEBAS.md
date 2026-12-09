# Acta de Entrega, Verificación QA y Despliegue Cloud — AutoTaller Pro

**Fecha de Cierre:** 2026-12-08  
**Rama Principal de Producción:** `main` (consolidada tras integrar `Dev` y retirar ramas temporales `Dev` y `QA`)  
**URL en Producción (HTTPS):** `https://taller-automotriz-1.onrender.com` (`GET /health` → `"status": "healthy"`, MySQL 8.4)  
**Suite Automatizada:** **92 pruebas PHPUnit (523 aserciones)** + `vendor/bin/pint --test` en verde.  
**Stack Verificado:** Laravel 13.x / PHP 8.4–8.5 (`declare(strict_types=1);`), MySQL 8.4 LTS (InnoDB), React 19 + Vite + Tailwind CSS v4, PHPUnit 11.

---

## 1. Pruebas Funcionales (E2E y Matriz Crítica `PT-001` a `PT-018`)

### A. Flujo Operativo Completo E2E (8 Pasos)
Validado mediante `Tests\Feature\E2E\WorkshopHappyPathE2ETest`:
1. Autenticación real (`POST /api/v1/auth/login`) y verificación de perfil (`/api/v1/auth/me`) para Recepcionista, Mecánico y Administrador.
2. Registro y búsqueda de cliente con validación de correo y unicidad compuesta.
3. Registro de vehículo vinculado al cliente activo con placa única y kilometraje válido.
4. Apertura atómica de orden generando folio `ORD-YYYY-NNNN` en estado `PENDIENTE`.
5. Asignación de mecánico activo y servicio activo con *snapshot* inmutable (`300000.00`), verificando que cambios posteriores en el catálogo (`220000.00`) no alteran la orden.
6. Registro de diagnóstico por el mecánico asignado y ciclo `EN_DIAGNOSTICO` → `EN_REPARACION` ↔ `EN_ESPERA_APROBACION`.
7. Cierre técnico pasando a `FINALIZADA`.
8. Entrega formal (`POST /api/v1/orders/{id}/deliver`) pasando a `ENTREGADA` con `delivered_at` y bloqueo estricto de solo lectura (`PUT` rechazado con HTTP `422`).

### B. Matriz Crítica (`PT-001` a `PT-018`)
Validada mediante `Tests\Feature\CriticalTestCasesTest` (18/18 casos en verde):
- `PT-001` / `PT-002`: Rechazo de duplicidad de cliente `(document_type, document_number)` y placa de vehículo.
- `PT-003`: Bloqueo de kilometraje regresivo sin aval de `Administrador` y justificación auditada.
- `PT-004` / `PT-005` / `PT-006`: Bloqueo de mecánicos inactivos, mecánicos duplicados en la misma orden y servicios inactivos.
- `PT-007`: Inmutabilidad de `unit_price` tras actualización de tarifas en catálogo.
- `PT-008` / `PT-009` / `PT-010`: Rechazo HTTP `422` al entregar sin `FINALIZADA`, bloqueo de edición en `ENTREGADA` y exigencia de motivo al cancelar.
- `PT-011` / `PT-012`: Concurrencia transaccional en folios y asignación de mecánicos (`lockForUpdate()`).
- `PT-013` a `PT-018`: Control RBAC (`HTTP 403`), timeout `30s` de IA (`HTTP 503`), respuestas inválidas/429/500 de IA (`HTTP 503`), sanitización PII Ley 1581 de 2012 y escape XSS.

---

## 2. Auditoría de Usabilidad (UX, Responsividad y Estados de UI)

Auditoria realizada sobre los componentes React (`src/views/`, `src/components/`) y la vista previa interactiva (`autotaller_design_preview.html`):
- **Responsividad Multidispositivo:** Uso consistente de rejillas adaptativas (`grid-cols-1 sm:grid-cols-2 lg:grid-cols-4`, `lg:col-span-4`/`lg:col-span-8`) y contenedores `overflow-x-auto` en tablas operativas y filtros para evitar desbordamiento horizontal en móvil y tablet.
- **Prevención de Doble Envío:** Botones de envío bloqueados (`disabled={loading}`) durante peticiones asíncronas en formularios de autenticación, recuperación OTP y modales de órdenes.
- **Estados Vacíos y Feedback Inline:** Mensajes claros de estado vacío (*"No se encontraron órdenes con los criterios actuales"*), validaciones *inline* en formularios y selector internacional de indicativos telefónicos (`COUNTRY_DIAL_CODES`) en recuperación de cuenta.
- **Flujo de Solicitud Autenticada y Propagación en Tiempo Real:** Solicitud de cita con campo `Placa / Matrícula` que redirige automáticamente a Login/Registro si no hay sesión activa y retoma los datos al volver; propagación automática de cada cita nueva a **Resumen**, **Citas**, **Órdenes Kanban**, **Clientes**, **Presupuestos (`#P-WEB`)** y **Facturación (`F-2026-W`)** con estadísticas de ganancias en tiempo real (**Día / Mes / Anual**) y persistencia sin pérdida al recargar (`mergeClientRequests` + `localStorage` + `BroadcastChannel`).
- **Módulos Operativos Adicionales:** Gestión completa de **07 Trabajadores** (alta, edición de perfil y asignación de espacios) y **08 Herramientas y Espacios del Taller** (bahías/elevadores y stock con alertas de mínimo).

---

## 3. Registro de Diagnóstico, Corrección de Errores y Hardening

1. **Corrección en `App\Http\Requests\Auth\LoginRequest`:**
   - *Hallazgo:* La regla `email:rfc,dns` bloqueaba con HTTP `422` cuentas sembradas con dominios internos (`.local` como `admin@taller.local` o entornos sin salida DNS).
   - *Solución:* Se ajustó a `email:rfc` en login manteniendo `email:rfc,dns` en el registro de clientes externos.
2. **Endpoint de Salud PaaS (`GET /health`):**
   - *Solución:* Expuesto en `routes/web.php` (adicional a `/api/v1/health`) verificando `DB::select('SELECT 1')` y escritura en `storage/framework`, retornando `200` o `503`.
3. **Hardening Reverse Proxy & Producción:**
   - Configurado `$middleware->trustProxies(at: '*')` en `bootstrap/app.php` para soportar TLS 1.3 detrás de balanceadores Railway/Render.
   - Configurado `URL::forceScheme('https')` en `AppServiceProvider` para producción y bloqueo estricto de Laravel Telescope cuando `APP_ENV !== 'local'`.

---

## 4. Artefactos de Despliegue PaaS (Railway / Render)

- [`Dockerfile`](../Dockerfile): Imagen PHP 8.4 CLI con `pdo_mysql`, `mbstring`, `intl`, `bcmath`, `zip`, `gd`, `opcache`, `pcntl`, Composer 2 y compilación Vite.
- [`start.sh`](../start.sh): Cacheo (`config:cache`, `route:cache`, `view:cache`), `migrate --force`, seeding controlado y arranque HTTP en `$PORT`.
- [`railway.json`](../railway.json) y [`render.yaml`](../render.yaml): Manifiestos declarativos con `healthcheckPath: /health`.
- [`.env.example`](../.env.example): Documentación completa de variables de base de datos, OpenAI, correo SMTP, SMS Twilio y producción PaaS.
