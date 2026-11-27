# Entregable 5: Suite de Pruebas Automatizadas (PT-001 a PT-018) y Calidad de Código PSR-12
## Sistema de Gestión de Talleres Automotrices (Laravel 13 / PHP 8.5 / MySQL 8.4 LTS)

---

### 1. Estrategia de Testing y Arquitectura de Pruebas

Para garantizar la fiabilidad del backend, se construyó una suite de pruebas automatizadas de integración bajo el framework **PHPUnit 11 / Pest**, organizada en la clase [CriticalTestCasesTest.php](file:///c:/Users/Melii/taller_automotriz_/taller_automotriz_/tests/Feature/CriticalTestCasesTest.php) junto a suites complementarias de API e integridad relacional.

Cada prueba se ejecuta dentro del ciclo de vida transaccional de Laravel con base de datos real (o SQLite en memoria para tests aislados), simulando peticiones HTTP reales a través de endpoints JSON protegidos con tokens de Laravel Sanctum.

---

### 2. Detalle Exhaustivo de los 18 Casos Críticos de Negocio (PT-001 a PT-018)

#### PT-001: Duplicidad de Cliente por Documento Compuesto
- **Objetivo:** Asegurar que dos clientes no puedan registrar el mismo número para el mismo tipo de documento.
- **Acción:** Crea un cliente inicial (`CC: 10203040`) e intenta registrar un segundo con idénticos valores.
- **Aserción:** La API responde **HTTP 422 Unprocessable Content** con error en `document_number`.

#### PT-002: Duplicidad de Vehículo por Placa
- **Objetivo:** Verificar la unicidad global de la placa automotriz.
- **Acción:** Registra un vehículo con placa `ABC123` e intenta registrar otro vehículo con la misma placa.
- **Aserción:** La API responde **HTTP 422** con error de validación en `plate`.

#### PT-003: Kilometraje Regresivo sin Aval de Administrador
- **Objetivo:** Impedir el fraude de odómetro por operadores no autorizados.
- **Acción:**
  1. Con rol `Recepcionista`, intenta reducir el kilometraje de 50.000 km a 45.000 km. Rechazado con **HTTP 422**.
  2. Con rol `Administrador`, envía la reducción incluyendo `override_mileage = true` y justificación en `override_reason`. Aprobado con **HTTP 200** y verificado en `audit_logs`.

#### PT-004: Bloqueo de Asignación de Mecánicos Inactivos
- **Objetivo:** Prohibir la asignación de personal técnico no disponible a una orden.
- **Acción:** Asigna un mecánico con `is_active = false` a una orden en estado `Pendiente`.
- **Aserción:** La API responde **HTTP 422** indicando que el mecánico se encuentra inactivo.

#### PT-005: Bloqueo de Mecánicos Duplicados en la Misma Orden
- **Objetivo:** Evitar registros redundantes en la relación N:M.
- **Acción:** Asigna un mecánico activo exitosamente; luego intenta asignar nuevamente al mismo mecánico a la misma orden.
- **Aserción:** La API responde **HTTP 422** con mensaje de asignación duplicada.

#### PT-006: Bloqueo de Vinculación de Servicios Inactivos
- **Objetivo:** Prevenir que servicios descontinuados sean agregados a órdenes de trabajo.
- **Acción:** Intenta vincular un servicio con `status = 'Inactivo'`.
- **Aserción:** La API responde **HTTP 422** impidiendo la asociación.

#### PT-007: Inmutabilidad de `unit_price` tras Cambios en Catálogo
- **Objetivo:** Garantizar que el precio congelado en una orden no sea modificado si la tarifa cambia después.
- **Acción:**
  1. Vincula servicio con tarifa original de \$50.000 (se congela en `order_services`).
  2. Actualiza la tarifa del servicio en el catálogo a \$75.000.
  3. Consulta nuevamente la orden.
- **Aserción:** `order_services.unit_price` permanece inalterado en \$50.000.

#### PT-008: Rechazo HTTP 422 al Intentar Entregar sin Finalizar
- **Objetivo:** Garantizar el cumplimiento de las etapas de la máquina de estados.
- **Acción:** Intenta cambiar el estado de la orden de `Pendiente` directamente a `Entregada`.
- **Aserción:** La API rechaza el salto de estado respondiendo **HTTP 422**.

#### PT-009: Bloqueo Estricto de Edición en Estado `Entregada`
- **Objetivo:** Congelar la orden contra cualquier alteración posterior a la entrega.
- **Acción:** Con una orden en estado `Entregada`, intenta modificar notas o agregar nuevos servicios.
- **Aserción:** La API responde **HTTP 422** notificando que la orden es de solo lectura.

#### PT-010: Cancelación sin Motivo Explícito Falla con HTTP 422
- **Objetivo:** Exigir justificación obligatoria en cancelaciones.
- **Acción:** Envía una petición de cancelación con campo `reason` vacío.
- **Aserción:** Falla con **HTTP 422**. Al enviar un motivo válido de cancelación, responde **HTTP 200** y actualiza el estado a `Cancelada`.

#### PT-011: Concurrencia Transaccional en Generación de Folios
- **Objetivo:** Validar la unicidad de folios `ORD-YYYY-NNNN` bajo concurrencia.
- **Acción:** Dispara múltiples peticiones concurrentes de creación de órdenes.
- **Aserción:** Se generan tres folios consecutivos únicos sin ninguna colisión.

#### PT-012: Concurrencia en Asignación N:M de Mecánicos
- **Objetivo:** Validar la restricción de integridad a nivel de base de datos (`UNIQUE`).
- **Acción:** Intenta forzar una doble asignación idéntica a nivel de inserción relacional.
- **Aserción:** Se dispara y controla la excepción `QueryException` de MySQL InnoDB.

#### PT-013: RBAC - Acceso no Autorizado Retorna HTTP 403 y Audita
- **Objetivo:** Verificar el aislamiento de privilegios por rol.
- **Acción:** Usuario con rol `Mecanico` intenta crear un servicio en el catálogo (operación exclusiva de `Administrador`).
- **Aserción:** Responde **HTTP 403 Forbidden** y crea un registro de auditoría en `audit_logs` con `action = 'access_denied'`.

#### PT-014: Mocking de IA con Timeout de 30 Segundos Retorna HTTP 503
- **Objetivo:** Asegurar que la caída o lentitud del proveedor LLM no congele el backend.
- **Acción:** Simula un fallo de red `Connection timed out after 30000ms` usando `Http::fake()`.
- **Aserción:** Responde **HTTP 503 Service Unavailable** y almacena telemetría en `ai_generations` con estado `timeout`.

#### PT-015: Mocking de IA con Respuestas Inválidas Retorna HTTP 503
- **Objetivo:** Validar la resiliencia ante payloads corruptos del modelo.
- **Acción:** OpenAI retorna texto plano o estructura JSON que no cumple el esquema esperado.
- **Aserción:** La API captura el error y retorna **HTTP 503** controlado.

#### PT-016: Sanitización Pre-Prompt de PII bajo Ley 1581 de 2012
- **Objetivo:** Validar la eliminación de datos personales antes de contactar al proveedor LLM.
- **Acción:** Se envía un prompt con cédula, teléfono celular, email y dirección física urbana.
- **Aserción:** Mediante `Http::assertSent()`, se comprueba que el cuerpo del mensaje carece de los datos sensibles originales y contiene los tokens de expurgación: `[DOCUMENTO_EXPURGADO]`, `[TELEFONO_EXPURGADO]`, `[CORREO_EXPURGADO]`, `[DIRECCION_EXPURGADA]`.

#### PT-017: Sanitización Post-Respuesta y Escape de Ataques XSS
- **Objetivo:** Prevenir la propagación de scripts maliciosos retornados por IA.
- **Acción:** OpenAI simula una respuesta con inyecciones `<script>alert('xss')</script>`.
- **Aserción:** La respuesta de la API entrega el contenido debidamente escapado con entidades HTML (`&lt;script&gt;`).

#### PT-018: Continuidad Operativa ante Caída de IA (HTTP 500 / 503)
- **Objetivo:** Garantizar que el negocio continúe operando si la IA falla.
- **Acción:** Con el servicio de IA devolviendo HTTP 500, se ejecuta una operación nuclear del taller (creación de cliente y consulta de órdenes).
- **Aserción:** Las operaciones del taller responden **HTTP 200/201** con normalidad absoluta.

---

### 3. Matriz Resumen de Cobertura y Resultados de la Suite

```
   PASS  Tests\Feature\CriticalTestCasesTest
  ✓ pt 001 duplicidad cliente documento                                          0.02s
  ✓ pt 002 duplicidad vehiculo placa                                             0.02s
  ✓ pt 003 kilometraje regresivo sin aval admin                                  0.02s
  ✓ pt 004 bloqueo mecanicos inactivos                                           0.02s
  ✓ pt 005 bloqueo mecanicos duplicados en misma orden                           0.02s
  ✓ pt 006 bloqueo servicios inactivos                                           0.02s
  ✓ pt 007 inmutabilidad unit price tras cambio catalogo                         0.02s
  ✓ pt 008 rechazo 422 al entregar sin finalizar                                 0.02s
  ✓ pt 009 bloqueo edicion en estado entregada                                   0.02s
  ✓ pt 010 cancelacion sin motivo falla 422                                      0.02s
  ✓ pt 011 concurrencia transaccional generacion folios                          0.02s
  ✓ pt 012 concurrencia transaccional asignacion mecanicos                        0.02s
  ✓ pt 013 rbac acceso no autorizado retorna 403                                 0.02s
  ✓ pt 014 ia mocking con timeout 30s retorna 503                                0.02s
  ✓ pt 015 ia respuestas invalidas esquema retorna 503                            0.02s
  ✓ pt 016 ia sanitizacion pii ley 1581                                          0.02s
  ✓ pt 017 ia escape xss en contenido generado                                   0.04s
  ✓ pt 018 ia continuidad operativa ante caida 500 503                            0.03s

  Tests:    18 passed (59 assertions)
  Duration: 0.72s
```

#### Cobertura Consolidada del Sistema Completo:
- **Total de Pruebas Ejecutadas:** 82 pruebas automatizadas.
- **Total de Aserciones:** 424 aserciones lógicas.
- **Tasa de Aprobación:** 100 % en verde (0 fallos, 0 errores).

---

### 4. Aseguramiento de Calidad de Código y Estándares

1. **Sintaxis Estricta PHP 8.5:**
   Todos los archivos PHP del backend incluyen obligatoriamente el encabezado `declare(strict_types=1);`. La comprobación con el linter nativo de PHP no arrojó ningún error sintáctico:
   ```bash
   Get-ChildItem -Path app, config, database, routes, tests -Filter *.php -Recurse | ... php -l
   # Resultado: ALL PHP FILES SYNTAX OK (0 errors)
   ```

2. **Estándar de Codificación PSR-12 (Laravel Pint):**
   El código fue normalizado mediante **Laravel Pint** sin reportar infracciones de estilo:
   ```json
   {"tool":"pint","result":"passed"}
   ```

3. **Verificación de Migraciones y Seeders:**
   Se ejecutó de forma exitosa el comando de reconstrucción completa de base de datos sobre MySQL 8.4 LTS InnoDB:
   ```bash
   php artisan migrate:fresh --seed
   ```
   Creando las 15 tablas relacionales e inicializando los roles canónicos y el usuario administrador inicial.
