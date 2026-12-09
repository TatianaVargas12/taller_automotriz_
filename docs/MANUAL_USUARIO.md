# Manual de Usuario — AutoTaller Pro

Guía operativa rápida para los cuatro perfiles del taller automotriz (**Administrador**, **Recepcionista**, **Mecánico** y **Cliente**).

---

## 1. Acceso y Recuperación de Cuenta

1. Ingresa al módulo de **Inicio de Sesión** con tu correo corporativo y contraseña.
2. Si olvidaste tu usuario o contraseña, haz clic en **¿Olvidaste tus credenciales?**:
   - Selecciona el tipo de recuperación (**Usuario** o **Contraseña**).
   - Elige el canal de entrega: **Correo Electrónico** o **Teléfono Móvil (SMS)** con selector desplegable de **indicativo internacional por país** (`🇨🇴 +57`, `🇪🇸 +34`, `🇲🇽 +52`, `🇺🇸 +1`, etc.).
   - Ingresa el **código de 6 dígitos** recibido (vigencia de 15 minutos, máximo 5 intentos, reenvío cada 60 segundos) y define una nueva contraseña segura (mínimo 8 caracteres, mayúscula, número y símbolo).

---

## 2. Operación por Rol (RBAC)

### A. Recepcionista (`receptionist`)
- **Registro de Cliente:** En *Clientes*, valida documento único `(tipo, número)` y correo válido. Desde el detalle del cliente puedes registrar inmediatamente su vehículo.
- **Registro de Vehículo:** Asocia placa única y kilometraje inicial `>= 0`.
- **Apertura de Orden (`ORD-YYYY-NNNN`):** Selecciona vehículo, ingresa kilometraje de ingreso (debe ser mayor o igual al último registrado) y falla reportada. La orden inicia en estado **Pendiente**.
- **Asignación:** Vincula al menos un **mecánico activo** y un **servicio activo** (el sistema congela automáticamente la tarifa del momento). Luego avanza la orden a **En Diagnóstico** o **En Reparación**.
- **Entrega:** Solo cuando la orden esté en **Finalizada**, confirma la entrega para pasar a **Entregada** (cierre definitivo de solo lectura).

### B. Mecánico (`mechanic`)
- **Panel de Órdenes Asignadas:** Visualiza exclusivamente las órdenes donde fuiste asignado.
- **Diagnóstico Técnico:** Registra hallazgos en `preliminary_diagnosis`, solicita aprobación del cliente (`En Espera de Aprobación`) si requiere repuestos adicionales y, al concluir la reparación, marca la orden como **Finalizada**.

### C. Administrador (`admin`)
- Posee control completo sobre clientes, vehículos, mecánicos (`Activo`/`Inactivo`), catálogo de tarifas e inventario.
- **Excepción de Kilometraje Regresivo:** Es el único rol autorizado para registrar un kilometraje inferior al histórico mediante justificación escrita obligatoria (auditada en `audit_logs`).
- **Asistente IA:** Genera historias de usuario y documentación técnica con protección automática de datos personales (Ley 1581 de 2012).

### D. Cliente (`client`)
- Consulta el estado en tiempo real de sus vehículos, diagnósticos aprobados e historial de órdenes de servicio sin acceso a información de otros clientes.
- **Solicitud de Cita en el Portal Público:** Puede diligenciar nombre, teléfono, **Placa / Matrícula** y descripción de la falla en el formulario *¿Lo miramos?*. Si aún no ha iniciado sesión, el sistema guarda temporalmente sus datos, lo redirige a iniciar sesión o registrarse y, al volver, retoma y envía automáticamente la solicitud.

---

## 3. Módulos del Panel de Administración (Tiempo Real)

1. **`01 Resumen`:** Alerta en vivo de solicitudes entrantes, 4 KPIs dinámicos y tabla general de vehículos en taller.
2. **`02 Citas`:** Panel de solicitudes en tiempo real (`Confirmar` / `Atendida`), formulario integrado **`+ Nueva cita`** y agenda diaria con persistencia garantizada al recargar la página (`F5`).
3. **`03 Órdenes de trabajo`:** Tablero Kanban de 5 etapas y vista de lista con ficha de descripción general completa y cambio de estado dinámico.
4. **`04 Clientes y vehículos`:** Directorio sincronizado con las nuevas citas y edición persistente de datos personales y del vehículo.
5. **`05 Presupuestos`:** Generación automática de presupuestos `#P-WEB` por cada cita nueva, envío por WhatsApp/Email, aprobación/rechazo y edición con recálculo automático de IVA (21%).
6. **`06 Facturación`:** Facturas automáticas `F-2026-W` vinculadas a cada presupuesto, registro rápido de cobro (`Registrar cobro`) y **Estadísticas de Ganancias en Tiempo Real (Día / Mes / Anual)**.
7. **`07 Trabajadores`:** Gestión del equipo técnico (agregar, editar perfil, disponibilidad y asignación de bahía/elevador).
8. **`08 Herramientas y Espacios`:** Control de ocupación de elevadores/bahías y stock de herramientas con buscador, filtro por categoría, ajuste `+`/`-` y alertas de stock bajo.

---

## 4. Ciclo de Vida de una Orden de Servicio

```text
[PENDIENTE] ──► [EN_DIAGNOSTICO] ──► [EN_REPARACION] ◄──► [EN_ESPERA_APROBACION]
     │                 │                     │
     │                 │                     ▼
     └───────► [CANCELADA] ◄─────────── [FINALIZADA] ──► [ENTREGADA (Solo Lectura)]
```
