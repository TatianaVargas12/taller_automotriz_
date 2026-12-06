# Pruebas Funcionales (E2E y Matriz Crítica PT-001 a PT-018) — Sprint 4

**Proyecto:** Sistema de Gestión Integral de Talleres Automotrices & Asistente IA  
**Suite Automatizada:** PHPUnit 11 (`php artisan test`)  
**Resultado Verificado:** **90 pruebas aprobadas (500 aserciones)** en **1.79 s** (100 % en verde).

---

## 1. Flujo Operativo Completo E2E (8 Pasos)

Implementado y validado en `tests/Feature/E2E/WorkshopHappyPathE2ETest.php` (`test_complete_8_step_workshop_operational_happy_path`):

1. **Autenticación Centralizada (`/api/v1/auth/login`):** Emisión de Bearer Token Sanctum y verificación de identidad/rol en `/api/v1/auth/me` para los perfiles `Recepcionista`, `Mecánico` y `Administrador`.
2. **Registro y Búsqueda de Cliente (`POST /api/v1/clients`, `GET /api/v1/clients?search=...`):** Validación de campos obligatorios, correo electrónico y unicidad compuesta `(document_type, document_number)`.
3. **Registro de Vehículo (`POST /api/v1/vehicles`):** Vinculación a cliente activo con placa única (`E2E-900`) y kilometraje `>= 0`.
4. **Apertura Atómica de Orden (`POST /api/v1/orders`):** Generación de folio secuencial `ORD-YYYY-NNNN` dentro de transacción con estado inicial `PENDIENTE`.
5. **Asignación de Mecánico y Servicio con Snapshot (`POST /api/v1/orders/{order}/mechanics`, `POST /api/v1/orders/{order}/services`):** Vinculación N:M sin duplicados y congelamiento de `unit_price` (`300000.00` por 2 unidades), verificando que cambios posteriores de tarifa en catálogo (`220000.00`) no alteran la orden.
6. **Diagnóstico Técnico y Aprobación (`PUT /api/v1/orders/{order}`, `POST /api/v1/orders/{order}/transition`):** El mecánico asignado registra `preliminary_diagnosis` y transiciona `EN_DIAGNOSTICO` → `EN_REPARACION` → `EN_ESPERA_APROBACION` → `EN_REPARACION`.
7. **Cierre Técnico:** El mecánico asignado transiciona la orden a `FINALIZADA`.
8. **Entrega Formal y Solo Lectura (`POST /api/v1/orders/{order}/deliver`):** El administrador confirma la entrega pasando a `ENTREGADA` con `delivered_at` registrado; cualquier intento posterior de edición (`PUT`) retorna HTTP `422`.

---

## 2. Matriz de Casos Críticos (`PT-001` a `PT-018`)

Validada en `tests/Feature/CriticalTestCasesTest.php` y `tests/Feature/Api/*`:

| Código | Caso Crítico Verificado | Resultado |
| :--- | :--- | :--- |
| `PT-001` | Rechazo de duplicidad de cliente `(document_type, document_number)` | Aprobado (`422`) |
| `PT-002` | Rechazo de duplicidad de vehículo por placa (`plate`) | Aprobado (`422`) |
| `PT-003` | Bloqueo de kilometraje regresivo sin aval de `Administrador` ni justificación | Aprobado (`422`) |
| `PT-004` | Bloqueo de asignación de mecánicos `Inactivos` | Aprobado (`422`) |
| `PT-005` | Prevención de mecánicos duplicados en la misma orden (`UNIQUE`) | Aprobado (`422`) |
| `PT-006` | Bloqueo de carga de servicios `Inactivos` en órdenes | Aprobado (`422`) |
| `PT-007` | Inmutabilidad de `unit_price` tras modificar tarifas del catálogo | Aprobado (`200`) |
| `PT-008` | Rechazo HTTP `422` al intentar entregar orden fuera de estado `FINALIZADA` | Aprobado (`422`) |
| `PT-009` | Bloqueo estricto de edición sobre órdenes en estado `ENTREGADA` | Aprobado (`422`) |
| `PT-010` | Exigencia de motivo justificado para cancelar orden (`CANCELADA`) | Aprobado (`422`) |
| `PT-011` | Concurrencia transaccional en generación de folios `ORD-YYYY-NNNN` (`lockForUpdate()`) | Aprobado |
| `PT-012` | Concurrencia transaccional en asignación N:M de mecánicos | Aprobado |
| `PT-013` | Control RBAC ante acceso a rutas sin privilegios del rol | Aprobado (`403`) |
| `PT-014` | Mocking de IA (`Http::fake()`) con timeout de 30 s retornando HTTP `503` | Aprobado (`503`) |
| `PT-015` | Respuesta inválida de esquema del LLM retornando HTTP `503` | Aprobado (`503`) |
| `PT-016` | Sanitización PII pre-prompt conforme a Ley 1581 de 2012 (`PiiSanitizerService`) | Aprobado |
| `PT-017` | Escape XSS post-respuesta en contenido generado por IA | Aprobado |
| `PT-018` | Continuidad operativa ante caídas HTTP `429` / `500` / `503` del proveedor IA | Aprobado (`503`) |

---

## 3. Pruebas Adicionales de Salud y Seguridad
- **Recuperación de Cuenta (`PasswordRecoveryApiTest`):** 10 pruebas verificando envío real por Email/SMS, hash SHA-256 de OTP, límite de 5 intentos, cooldown de 60 s, un solo uso y respuestas anti-enumeración.
- **Healthcheck Cloud (`WorkshopHappyPathE2ETest`):** Verificación de `GET /health` y `GET /api/v1/health` retornando HTTP `200` (`status: healthy`).
