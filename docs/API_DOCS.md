# Documentación de API REST — AutoTaller Pro (`/api/v1`)

**Versión:** `1.0.0-MVP`  
**Formato:** `application/json`  
**Autenticación:** Bearer Token (`Laravel Sanctum`) en cabecera `Authorization: Bearer <token>`

---

## 1. Convenciones Generales

### Estructura de Respuesta Estándar
```json
{
  "success": true,
  "message": "Operación completada exitosamente.",
  "data": {}
}
```

### Códigos de Estado HTTP
- `200 OK`: Consulta o actualización exitosa.
- `201 Created`: Recurso creado correctamente.
- `401 Unauthorized`: Token ausente, inválido o revocado.
- `403 Forbidden`: El rol autenticado no tiene permisos sobre el recurso o acción.
- `422 Unprocessable Entity`: Error de validación (`FormRequest`) o regla de dominio (ej. kilometraje regresivo sin aval de Admin, entrega sin estado `FINALIZADA`, edición de orden `ENTREGADA`).
- `429 Too Many Requests`: Cooldown activo en reenvío de códigos OTP.
- `503 Service Unavailable`: Degradación controlada (ej. caída/timeout del proveedor de IA o fallo de conectividad en `/health`).

---

## 2. Salud y Monitoreo (Sin Autenticación)

| Método | Endpoint | Descripción |
| :--- | :--- | :--- |
| `GET` | `/health` | Verifica conexión activa a MySQL 8.4 (`SELECT 1`) y escritura en `storage/framework`. Retorna `200` (`healthy`) o `503` (`degraded`). |
| `GET` | `/api/v1/health` | Alias JSON bajo el prefijo API v1. |

---

## 3. Autenticación y Recuperación de Cuenta

| Método | Endpoint | Roles | Descripción |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/v1/auth/login` | Público | Autentica usuario (`email`, `password`, `device_name`) y retorna Bearer token. |
| `POST` | `/api/v1/auth/logout` | Autenticado | Revoca el token Sanctum actual. |
| `GET` | `/api/v1/auth/me` | Autenticado | Retorna el perfil y roles del usuario autenticado. |
| `POST` | `/api/v1/auth/recovery/username` | Público | Envía recordatorio de usuario al canal elegido (`email` o `phone`) con respuesta anti-enumeración. |
| `POST` | `/api/v1/auth/recovery/password/request` | Público | Genera OTP de 6 dígitos (hash SHA-256, caducidad 15 min, cooldown 60 s) y lo envía por Email o SMS. |
| `POST` | `/api/v1/auth/recovery/password/verify-code` | Público | Valida OTP (máximo 5 intentos) y emite `reset_token` temporal. |
| `POST` | `/api/v1/auth/recovery/password/reset` | Público | Cambia la contraseña usando `reset_token` y revoca el código de un solo uso. |

---

## 4. Clientes (`/api/v1/clients`)

- **Roles permitidos:** `admin`, `receptionist` (lectura propia para `client`; eliminación lógica solo `admin`).

| Método | Endpoint | Descripción |
| :--- | :--- | :--- |
| `GET` | `/api/v1/clients?search=...` | Lista paginada con búsqueda por nombre, documento o correo. |
| `POST` | `/api/v1/clients` | Registra cliente validando `email:rfc,dns` y unicidad compuesta `(document_type, document_number)`. |
| `GET` | `/api/v1/clients/{client}` | Detalle del cliente (un `client` solo ve su propio registro). |
| `PUT` | `/api/v1/clients/{client}` | Actualiza información del cliente. |
| `DELETE` | `/api/v1/clients/{client}` | Soft delete del cliente (`admin`). |

---

## 5. Vehículos (`/api/v1/vehicles`)

| Método | Endpoint | Roles | Descripción |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/vehicles` | `admin`, `receptionist` | Listado paginado de vehículos con filtro por placa/marca. |
| `POST` | `/api/v1/vehicles` | `admin`, `receptionist` | Registra vehículo vinculado a cliente activo con `plate` única y `current_mileage >= 0`. |
| `GET` | `/api/v1/vehicles/{vehicle}` | `admin`, `receptionist`, `client` | Detalle del vehículo. |
| `PUT` | `/api/v1/vehicles/{vehicle}` | `admin`, `receptionist` | Actualiza datos y valida kilometraje monótono. |
| `GET` | `/api/v1/vehicles/{vehicle}/history` | `admin`, `receptionist`, `mechanic`, `client` | Historial de órdenes de servicio asociadas al vehículo. |
| `DELETE` | `/api/v1/vehicles/{vehicle}` | `admin` | Soft delete del vehículo. |

---

## 6. Mecánicos y Catálogo de Servicios

### Mecánicos (`/api/v1/mechanics`)
| Método | Endpoint | Roles | Descripción |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/mechanics` | `admin`, `receptionist` | Lista de mecánicos técnicos. |
| `POST` | `/api/v1/mechanics` | `admin` | Crea mecánico validando documento único. |
| `PUT` | `/api/v1/mechanics/{mechanic}` | `admin` | Actualiza perfil técnico. |
| `PATCH` | `/api/v1/mechanics/{mechanic}/status` | `admin` | Activa o inactiva un mecánico (`is_active`). |
| `DELETE` | `/api/v1/mechanics/{mechanic}` | `admin` | Elimina mecánico sin órdenes activas. |

### Servicios (`/api/v1/services`)
| Método | Endpoint | Roles | Descripción |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/services` | `admin`, `receptionist`, `mechanic` | Consulta el catálogo de servicios (`base_price >= 0`). |
| `POST` | `/api/v1/services` | `admin` | Crea servicio en el catálogo. |
| `PUT` | `/api/v1/services/{service}` | `admin` | Actualiza tarifa o estado (`Activo`/`Inactivo`) sin alterar órdenes históricas. |
| `DELETE` | `/api/v1/services/{service}` | `admin` | Soft delete del servicio. |

---

## 7. Órdenes de Servicio & Máquina de Estados (`/api/v1/orders`)

| Método | Endpoint | Roles | Descripción |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/orders` | Todos los roles | Listado paginado de órdenes (filtrado automático para `client` y `mechanic`). |
| `POST` | `/api/v1/orders` | `admin`, `receptionist` | Abre orden en estado `PENDIENTE` generando folio atómico `ORD-YYYY-NNNN` con `lockForUpdate()`. Rechaza kilometraje regresivo salvo `allow_lower_mileage=true` + motivo por `admin`. |
| `GET` | `/api/v1/orders/{order}` | Todos los roles | Detalle completo de orden, servicios con snapshot y mecánicos asignados. |
| `PUT` | `/api/v1/orders/{order}` | `admin`, `receptionist`, `mechanic` | Actualiza notas o diagnóstico preliminar (bloqueado con HTTP 422 en `ENTREGADA`/`CANCELADA`). |
| `POST` | `/api/v1/orders/{order}/services` | `admin`, `receptionist` | Agrega servicio activo copiando `base_price` en `unit_price` (snapshot) y recalculando `total`. |
| `DELETE` | `/api/v1/orders/{order}/services/{orderService}` | `admin`, `receptionist` | Retira línea de servicio y recalcula `total`. |
| `POST` | `/api/v1/orders/{order}/mechanics` | `admin`, `receptionist` | Asigna mecánico activo sin duplicados (`UNIQUE(order_id, mechanic_id)`). |
| `DELETE` | `/api/v1/orders/{order}/mechanics/{mechanic}` | `admin`, `receptionist` | Desasigna mecánico. |
| `POST` | `/api/v1/orders/{order}/transition` | `admin`, `receptionist`, `mechanic` | Avanza estado (`EN_DIAGNOSTICO`, `EN_REPARACION`, `EN_ESPERA_APROBACION`, `FINALIZADA`) registrando auditoría en `order_status_history`. |
| `POST` | `/api/v1/orders/{order}/deliver` | `admin`, `receptionist` | Entrega formal al cliente. Exige estado `FINALIZADA` (HTTP 422 en otro caso) y bloquea la orden en `ENTREGADA`. |
| `POST` | `/api/v1/orders/{order}/cancel` | `admin`, `receptionist` | Cancela orden desde estados previos a `FINALIZADA` exigiendo `cancellation_reason`. |
| `GET` | `/api/v1/orders/{order}/history` | Todos los roles | Historial completo de transiciones de estado. |

---

## 8. Asistente IA BFF (`/api/v1/ai`)

- **Roles permitidos:** `admin`, `receptionist`
- **Seguridad:** Sanitización previa `PiiSanitizerService` (expurga cédulas, teléfonos, correos y direcciones según Ley 1581 de 2012), timeout de 30 s, escape XSS post-respuesta y HTTP 503 controlado ante fallos o HTTP 429/500 del proveedor LLM.

| Método | Endpoint | Descripción |
| :--- | :--- | :--- |
| `POST` | `/api/v1/ai/generate-user-story` | Genera historia de usuario técnica en JSON estructurado (`title`, `user_story`, `acceptance_criteria`, `technical_notes`). |
| `POST` | `/api/v1/ai/generate-docs` | Genera documentación técnica estructurada de endpoints/módulos. |
