# Entregable 4: Validaciones Estrictas de Dominio e Invariante de Odómetro Monótono
## Sistema de Gestión de Talleres Automotrices (Laravel 13 / PHP 8.5 / MySQL 8.4 LTS)

---

### 1. Filosofía de Validación y Reglas de Dominio Invariantes

En el backend de un taller automotriz profesional, la validez de los datos no puede delegarse al cliente HTTP ni depender exclusivamente de restricciones en interfaces gráficas. La integridad del sistema descansa sobre dos capas complementarias:
1. **Validación Semántica de Entrada (`FormRequest`):** Tipado estricto, longitudes máximas, formatos normalizados y reglas condicionales.
2. **Validación de Dominio en Servicios (`app/Services/`):** Comprobación de invariantes de negocio complejas que requieren consultas cruzadas en la base de datos o evaluaciones de roles con privilegios especiales.

---

### 2. Módulo de Clientes: Unicidad Compuesta y Validación de Email

#### 2.1. Unicidad Compuesta `(document_type, document_number)`
En el contexto colombiano y latinoamericano, dos personas distintas pueden compartir el mismo número de identificación si pertenecen a tipos documentales diferentes (por ejemplo, una Cédula de Ciudadanía `10203040` y un Pasaporte o Cédula de Extranjería `10203040`). Sin embargo, es inadmisible que existan dos registros con el mismo tipo y número documental.

- **Migración MySQL:**
  ```php
  $table->unique(['document_type', 'document_number'], 'clients_doc_unique');
  ```
- **Regla en `StoreClientRequest`:**
  ```php
  Rule::unique('clients', 'document_number')
      ->where('document_type', $this->input('document_type'))
      ->whereNull('deleted_at')
  ```
- **Comportamiento (Validado en PT-001):**
  Si se intenta registrar un cliente con un documento ya existente para ese tipo, la API responde inmediatamente con **HTTP 422** indicando: *"El documento de identificación ya se encuentra registrado para este tipo de documento."*

#### 2.2. Validación de Correo Electrónico
Se aplica validación de formato RFC estricta y verificación DNS (`email:rfc,dns`), garantizando que la dirección ingresada cumpla con los estándares internacionales de mensajería y que el dominio exista.

---

### 3. Módulo de Vehículos e Invariante del Odómetro Monótono

Uno de los mayores fraudes en la industria automotriz y en la gestión de flotas es la alteración retroactiva del kilometraje (odómetro). El sistema implementa una **Regla de Monotonía Creciente** no negociable:

$$\text{Nuevo Kilometraje} \ge \text{Último Kilometraje Registrado}$$

```
                [ Petición de Actualización de Kilometraje ]
                                     │
                                     ▼
                ¿Nuevo Kilometraje >= Kilometraje Actual?
                                     │
                 ┌───────────────────┴───────────────────┐
                 │ SÍ                                    │ NO
                 ▼                                       ▼
       [ Actualiza Kilometraje ]                 ¿Usuario es Administrador
                                                  con justificación escrita?
                                                         │
                                         ┌───────────────┴───────────────┐
                                         │ SÍ                            │ NO
                                         ▼                               ▼
                               [ Registra en audit_logs ]       [ HTTP 422 Rechazado ]
                               [ Aplica Excepción Admin ]       (PT-003)
```

#### 3.1. Detección y Rechazo Estricto (PT-003)
Si un usuario con rol de `Recepcionista` o `Mecanico` intenta registrar un kilometraje inferior (por ejemplo, registrar 45.000 km en un vehículo cuyo odómetro actual marca 50.000 km), la operación es bloqueada automáticamente con **HTTP 422 Unprocessable Content**:

```json
{
  "success": false,
  "message": "Los datos proporcionados no son válidos.",
  "errors": {
    "current_mileage": [
      "El nuevo kilometraje (45000 km) no puede ser inferior al último registrado en el vehículo (50000 km)."
    ]
  }
}
```

#### 3.2. Flujo de Excepción Exclusivo para Administrador
Existen contingencias legítimas de taller que pueden justificar una lectura inferior (por ejemplo: reemplazo del tablero de instrumentos / odómetro digital por una pieza nueva de fábrica). Para estos casos excepcionales:
1. La solicitud debe provenir de un usuario con rol **`Administrador`** (`$user->isAdmin()`).
2. Se debe adjuntar de forma obligatoria el flag `override_mileage = true`.
3. Se debe incluir una justificación escrita detallada en el campo `override_reason` (longitud mínima de 10 caracteres).
4. El sistema ejecuta la actualización pero crea un registro inmutable en la tabla `audit_logs`:
   - `action`: `'mileage_override'`
   - `previous_values`: Kilometraje previo (ej. 50.000 km).
   - `new_values`: Nuevo kilometraje registrado (ej. 10.000 km) y motivo consignado.
   - `user_id`: Identificador del administrador responsable.

---

### 4. Integridad en Mecánicos y Catálogo de Servicios

#### 4.1. Bloqueo de Personal Técnico Inactivo (PT-004)
Un mecánico puede encontrarse en estado `Inactivo` debido a incapacidad médica, vacaciones o desvinculación laboral. El backend verifica su estado operativo (`is_active === true`) antes de permitir cualquier vinculación a una orden de servicio. Intentar asignar un mecánico inactivo es rechazado con **HTTP 422**.

#### 4.2. Bloqueo de Servicios Inactivos (PT-006)
Los servicios retirados de la oferta comercial o marcados con estado `Inactivo` no pueden ser agregados a nuevas órdenes de trabajo ni a cotizaciones en curso. El endpoint responde **HTTP 422**.

#### 4.3. Validación de Tarifas No Negativas
El campo `base_price` en el catálogo de servicios debe ser un valor decimal mayor o igual a cero (`numeric|min:0`), evitando precios negativos o inconsistencias contables.

---

### 5. Soft Deletes e Integridad Referencial en Motor MySQL InnoDB

Para cumplir con principios de no repudio y auditoría legal, los registros maestros de clientes, vehículos y servicios no se eliminan físicamente de la base de datos:

- **Mecanismo:** Trait `Illuminate\Database\Eloquent\SoftDeletes` (`deleted_at TIMESTAMP NULL`).
- **Comportamiento en Consultas:** Las consultas estándar aplican automáticamente el filtro `WHERE deleted_at IS NULL`.
- **Integridad Foránea:** Todas las relaciones foráneas hacia tablas transaccionales (`orders`, `order_services`, `order_mechanic`) están protegidas mediante la cláusula `ON DELETE RESTRICT` en MySQL InnoDB. Esto impide que un registro con historial operativo sea borrado a nivel de motor, garantizando la consistencia perpetua de los datos.
