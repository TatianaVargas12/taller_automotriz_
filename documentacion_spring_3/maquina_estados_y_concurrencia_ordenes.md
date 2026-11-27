# Entregable 3: Máquina de Estados Finita y Concurrencia Transaccional en Órdenes
## Sistema de Gestión de Talleres Automotrices (Laravel 13 / PHP 8.5 / MySQL 8.4 LTS)

---

### 1. Ciclo de Vida de las Órdenes de Servicio

El módulo central del taller automotriz es la gestión de **Órdenes de Servicio (`orders`)**. Su evolución temporal está gobernada por una **Máquina de Estados Finita (FSM)** estricta, implementada a través del enumerado PHP con tipo nativo `OrderStatus`:

```php
enum OrderStatus: string
{
    case PENDIENTE = 'Pendiente';
    case EN_DIAGNOSTICO = 'En Diagnostico';
    case EN_REPARACION = 'En Reparacion';
    case EN_ESPERA_APROBACION = 'En Espera de Aprobacion';
    case FINALIZADA = 'Finalizada';
    case ENTREGADA = 'Entregada';
    case CANCELADA = 'Cancelada';
}
```

---

### 2. Diagrama de Transiciones y Reglas de Negocio Invariantes

```
                      ┌──────────────────────┐
                      │      PENDIENTE       │
                      └──────────┬───────────┘
                                 │
                 ┌───────────────┴───────────────┐
                 │                               │
                 ▼                               ▼
      ┌──────────────────────┐        ┌──────────────────────┐
      │    EN DIAGNOSTICO    │        │    EN REPARACION     │
      └──────────┬───────────┘        └──────────▲───────────┘
                 │                               │
                 │                               │  (Aprobado)
                 ▼                               ▼
      ┌──────────────────────────────────────────────────────┐
      │                EN ESPERA DE APROBACION               │
      └──────────────────────────┬───────────────────────────┘
                                 │
                                 ▼
                      ┌──────────────────────┐
                      │      FINALIZADA      │
                      └──────────┬───────────┘
                                 │
                                 ▼
                      ┌──────────────────────┐
                      │      ENTREGADA       │  <── Estado Terminal / Read-Only
                      └──────────────────────┘

       [ Cualquier estado previo a FINALIZADA ] ──> CANCELADA (Exige Motivo)
```

#### 2.1. Regla Invariante de Entrada a Reparación / Diagnóstico
Para transicionar de `Pendiente` a `En Reparacion` o `En Diagnostico`:
- La orden **debe tener al menos un (1) servicio activo vinculado** en `order_services`.
- La orden **debe tener al menos un (1) mecánico activo asignado** en `order_mechanic`.
- Si alguna de estas condiciones no se cumple, la API aborta la transición respondiendo **HTTP 422 Unprocessable Content** con los detalles de las precondiciones insatisfechas.

#### 2.2. Regla Invariante de Entrega de Vehículo
- Un vehículo solo puede ser entregado (`Entregada`) si la orden se encuentra previamente en estado **`Finalizada`**.
- Está terminantemente prohibido saltar directamente desde estados como `Pendiente`, `En Diagnostico` o `En Reparacion` a `Entregada`. Cualquier intento es rechazado con **HTTP 422**.

#### 2.3. Congelamiento y Bloqueo de Solo Lectura (`Entregada`)
- Una vez la orden alcanza el estado `Entregada`, entra en modo **Read-Only irreversible** (`isReadOnly()` / `isTerminal()`).
- El backend bloquea cualquier intento de:
  - Modificar notas o información básica de la orden.
  - Agregar o remover servicios.
  - Asignar o remover mecánicos.
  - Modificar precios o cantidades.
  - Efectuar cambios de estado posteriores.
- Todo intento de edición responde con **HTTP 422**.

#### 2.4. Cancelación Justificada
- La cancelación (`Cancelada`) solo está permitida desde estados previos a `Finalizada`.
- Es un requisito estricto enviar un motivo de cancelación (`reason`, longitud mínima de 5 caracteres). Si el motivo se omite o viaja vacío, la API rechaza la petición con **HTTP 422**.
- Si la orden ya está en estado `Finalizada` o `Entregada`, la cancelación es rechazada.

---

### 3. Apertura Atómica de Órdenes y Generación Concurrente de Folios

Para evitar duplicidad de folios o condiciones de carrera (Race Conditions) cuando múltiples recepcionistas abren órdenes simultáneamente, se implementó un mecanismo transaccional de alta concurrencia en [OrderDomainService.php](file:///c:/Users/Melii/taller_automotriz_/taller_automotriz_/app/Services/OrderDomainService.php):

#### Implementación con Bloqueo Pesimista en MySQL InnoDB:
```php
public function generateOrderNumber(): string
{
    $year = date('Y');
    $prefix = "ORD-{$year}-";

    // Bloqueo pesimista para lectura y actualización exclusiva dentro de la transacción
    $lastOrder = Order::where('order_number', 'LIKE', "{$prefix}%")
        ->lockForUpdate()
        ->orderByDesc('id')
        ->first();

    if (! $lastOrder) {
        return "{$prefix}0001";
    }

    $lastSequence = (int) substr($lastOrder->order_number, -4);
    $nextSequence = str_pad((string) ($lastSequence + 1), 4, '0', STR_PAD_LEFT);

    return "{$prefix}{$nextSequence}";
}
```

- **Garantía ACID:** La operación se ejecuta íntegramente dentro de un bloque `DB::transaction()`.
- **Formato Correlativo:** `ORD-YYYY-NNNN` (ejemplo: `ORD-2026-0001`).
- **Validado en PT-011:** Tres peticiones simultáneas generan tres folios consecutivos únicos sin colisión de claves.

---

### 4. Snapshot Inmutable de Precios en `order_services`

Para salvaguardar la contabilidad y la validez legal de las cotizaciones y facturas del taller frente a futuras modificaciones en el catálogo de servicios:

1. Cuando un servicio se agrega a una orden (`POST /api/v1/orders/{order}/services`), el backend lee el `base_price` actual de la tabla `services`.
2. Se realiza una copia física (**Snapshot**) de dicho valor en la columna `order_services.unit_price`.
3. El subtotal del ítem se calcula de forma segura en el servidor:
   $$\text{subtotal} = \text{quantity} \times \text{unit\_price}$$
4. El total consolidado de la orden (`orders.total`) se actualiza mediante la suma de todos los subtotales:
   $$\text{total} = \sum \text{subtotal}_i$$

#### Comportamiento frente a variaciones de tarifas (Validado en PT-007):
Si el Administrador incrementa el precio de "Alineación y Balanceo" de \$60.000 a \$85.000 en el catálogo general, **las órdenes creadas previamente conservan su tarifa congelada de \$60.000**. El valor en la orden nunca se recalcula con base en el catálogo actual, preservando la inmutabilidad histórica.

---

### 5. Asignación N:M de Mecánicos sin Duplicados

La relación entre órdenes y personal técnico está normalizada en la tabla pivote `order_mechanic`, la cual cuenta con una clave única compuesta en motor:

```sql
UNIQUE KEY `order_mechanic_order_id_mechanic_id_unique` (`order_id`, `mechanic_id`)
```

- **Validación Lógica:** Antes de insertar, el servicio comprueba si el mecánico ya se encuentra vinculado a la orden. Si ya existe, responde **HTTP 422**.
- **Seguridad en Concurrencia (PT-012):** En el caso extremo de dos hilos que superen la validación lógica en milisegundos idénticos, el motor MySQL InnoDB rechaza la segunda inserción mediante una violación de restricción única (`QueryException`), garantizando que jamás existan asignaciones redundantes en la base de datos.
- **Validación de Disponibilidad:** Solo se pueden asignar mecánicos que tengan `is_active = true` (PT-004).

---

### 6. Auditoría y Trazabilidad Histórica (`order_status_history`)

Cada modificación en el estado de una orden se registra automáticamente en la tabla de auditoría `order_status_history`:

| Columna | Tipo | Descripción |
| :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED | Identificador primario del evento |
| `order_id` | BIGINT UNSIGNED | Referencia a la orden intervenida (FK) |
| `user_id` | BIGINT UNSIGNED | Usuario que autorizó o ejecutó la acción (FK) |
| `from_status` | VARCHAR(50) | Estado previo de la orden |
| `to_status` | VARCHAR(50) | Nuevo estado alcanzado |
| `reason` | TEXT (nullable) | Motivo de la transición o justificación de cancelación |
| `created_at` | TIMESTAMP | Fecha y hora exacta de la transición |
