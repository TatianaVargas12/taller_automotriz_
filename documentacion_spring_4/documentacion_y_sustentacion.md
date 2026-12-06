# Documentación y Sustentación Final — Sprint 4

Resumen de los entregables técnicos generados en la raíz del repositorio y en la carpeta `docs/` para evaluación académica y entrega profesional.

---

## 1. Inventario de Entregables de Documentación

| Entregable | Ubicación | Contenido Principal |
| :--- | :--- | :--- |
| **Guía Principal del Proyecto** | `README.md` | Arquitectura Monolito Modular, stack tecnológico, instrucciones de instalación local (XAMPP/Laravel), guía de despliegue PaaS (Railway/Render) y tabla de credenciales/permisos por rol (`admin`, `receptionist`, `mechanic`, `client`). |
| **Documentación de API REST** | `docs/API_DOCS.md` | Especificación de endpoints `/api/v1/...`, contratos JSON, códigos HTTP (`200`, `201`, `401`, `403`, `422`, `429`, `503`), máquina de estados de órdenes y BFF de IA. |
| **Colección Postman v2.1** | `docs/postman_collection.json` | Colección importable y validada con carpetas por módulo, variables (`base_url`, `token`) y script de prueba que guarda automáticamente el Bearer Token al autenticar. |
| **Manual de Usuario** | `docs/MANUAL_USUARIO.md` | Guía operativa paso a paso para Recepcionista, Mecánico, Administrador y Cliente, flujo de recuperación OTP (Email/SMS con indicativos de país) y diagrama de estados. |
| **Acta de Entrega y Pruebas** | `docs/ACTA_ENTREGA_Y_PRUEBAS.md` | Consolidado verificable de pruebas E2E, matriz `PT-001` a `PT-018`, auditoría UX/UI, registro de correcciones/hardening y checklist PaaS. |

---

## 2. Guion Breve para Sustentación

1. **Arquitectura y Seguridad:** Mostrar separación de capas (`FormRequest` → `Controllers` → `Services` → `Models`) con `declare(strict_types=1);`, RBAC por middleware `role:`, auditoría en `audit_logs` y protección PII Ley 1581 de 2012 en el adaptador de IA (`PiiSanitizerService` + `OpenAiAdapter`).
2. **Integridad Transaccional y Máquina de Estados:** Explicar generación atómica de folios `ORD-YYYY-NNNN` con `lockForUpdate()`, *snapshot* de precios en `order_services.unit_price`, restricción de kilometraje monótono y bloqueo de edición tras `ENTREGADA`.
3. **Calidad Verificada:** Ejecutar en vivo `php artisan test` (90 pruebas, 500 aserciones aprobadas) y `vendor/bin/pint --test` (`passed`).
4. **Colección Postman & Cloud:** Importar `docs/postman_collection.json`, ejecutar `GET /health` y `POST /api/v1/auth/login` para demostrar el flujo completo contra entorno local o PaaS HTTPS.
