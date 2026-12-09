# AutoTaller Pro — Sistema de Gestión Integral de Talleres Automotrices & Asistente IA

Plataforma web **Monolito Modular** para la gestión operativa, técnica y administrativa de talleres automotrices, con control de acceso basado en roles (RBAC), máquina de estados finita para órdenes de servicio, trazabilidad inmutable de tarifas, recuperación de cuentas vía Email/SMS y asistente IA con sanitización PII (Ley 1581 de 2012).

---

## 1. Arquitectura y Stack Tecnológico

| Capa | Tecnología | Descripción |
| :--- | :--- | :--- |
| **Backend Core** | **Laravel 13.x / PHP 8.4–8.5 (`declare(strict_types=1);`)** | API REST bajo `/api/v1`, FormRequests, Servicios de Dominio (`app/Services/`), Políticas RBAC (`role:`) y Laravel Sanctum. |
| **Base de Datos** | **MySQL 8.4 LTS (InnoDB)** | Integridad referencial, unicidad compuesta, bloqueo pesimista (`lockForUpdate()`) para folios `ORD-YYYY-NNNN` y auditoría (`audit_logs`, `order_status_history`). |
| **Frontend** | **React 19 + TypeScript + Vite + Tailwind CSS v4** | SPA modular (`src/views/`, `src/components/`) con portal público del cliente, solicitud de citas con redirección autenticada y panel administrativo de 8 módulos en tiempo real con persistencia ante recargas. |
| **Asistente IA (BFF)** | **OpenAI API (`OpenAiAdapter`)** | `AiProviderInterface` con timeout de 30 s, sanitización pre-prompt `PiiSanitizerService` (Ley 1581) y escape XSS post-respuesta. |
| **Pruebas Automatizadas** | **PHPUnit 11** | 92 pruebas de integración y E2E (523 aserciones, incluyendo Matriz Crítica `PT-001` a `PT-018`, `ClientRequestApiTest` y flujo operativo de 8 pasos). |
| **Despliegue Cloud (PaaS)** | **Docker + Render / Railway** | Contenedor reproducible (`Dockerfile`, `start.sh`) desplegado desde la rama **`main`**, TLS 1.3 detrás de `TrustProxies` y endpoint `/health`. |

---

## 2. Entorno Desplegado en la Nube (PaaS)

- **URL Pública Staging / Producción (HTTPS):** `https://taller-automotriz-1.onrender.com`
- **Healthcheck Cloud:** `GET /health` y `GET /api/v1/health` (verifica `SELECT 1` en MySQL 8.4 y permisos de escritura en `storage/framework`).
- **Configuración PaaS incluida:**
  - [`Dockerfile`](Dockerfile)
  - [`start.sh`](start.sh)
  - [`railway.json`](railway.json)
  - [`render.yaml`](render.yaml)

---

## 3. Instalación y Ejecución Local (XAMPP / Laravel)

### Requisitos
- PHP `>= 8.2` (recomendado PHP 8.4 / 8.5 con extensiones `pdo_mysql`, `mbstring`, `intl`, `bcmath`, `zip`).
- MySQL 8.4 LTS (o MariaDB / XAMPP MySQL).
- Composer 2.x y Node.js 20+ (para compilar el frontend Vite).

### Pasos de Instalación
```bash
# 1. Instalar dependencias PHP
composer install

# 2. Configurar variables de entorno
cp .env.example .env
php artisan key:generate

# 3. Configurar conexión MySQL en .env (DB_DATABASE=taller_automotriz)
# Crear la base de datos en MySQL / phpMyAdmin y ejecutar migraciones + seeders:
php artisan migrate:fresh --seed

# 4. (Opcional) Compilar activos frontend
npm install && npm run build

# 5. Iniciar servidor local
php artisan serve
```

### Ejecución de Pruebas y Linter
```bash
# Ejecutar toda la suite (92 pruebas / 523 aserciones)
php artisan test

# Verificar estándar de código PSR-12
vendor/bin/pint --test
```

---

## 4. Despliegue en Plataforma PaaS (Render / Railway)

1. Conecta este repositorio en **Render** o **Railway** apuntando a la rama **`main`**.
2. Añade un servicio **MySQL 8.4** y enlaza las variables `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
3. Configura en el panel PaaS:
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_URL=https://<tu-subdominio>`
   - `APP_KEY=base64:...`
   - `OPENAI_API_KEY=sk-...`
   - `TELESCOPE_ENABLED=false`
   - `RUN_SEEDERS=true` (en el primer arranque para poblar roles y administrador inicial).
4. La plataforma construirá el `Dockerfile` y ejecutará `./start.sh` automáticamente (`config:cache`, `route:cache`, `view:cache`, `migrate --force` y arranque HTTP en `$PORT`), validando disponibilidad en `/health`.

---

## 5. Usuarios y Credenciales de Prueba por Rol

> Los roles base (`admin`, `receptionist`, `mechanic`, `client`) son sembrados por `RoleSeeder` y el usuario administrador inicial por `AdminUserSeeder` usando las variables `ADMIN_*` de `.env`.

| Rol | Correo de Acceso | Contraseña | Permisos Principales |
| :--- | :--- | :--- | :--- |
| **Administrador** (`admin`) | `admin@taller.local` *(por defecto en `.env.example`)* | `AdminSecure2026!*` | Acceso total: usuarios, mecánicos, catálogo de servicios, anulación/entrega de órdenes, auditoría, asistente IA y override de kilometraje con justificación. |
| **Recepcionista** (`receptionist`) | *(Creado desde panel Admin / Seeder de pruebas)* | *(Definida al crear)* | Gestión de clientes y vehículos, apertura de órdenes (`ORD-YYYY-NNNN`), asignación de servicios/mecánicos, entrega y asistente IA. |
| **Mecánico** (`mechanic`) | *(Vinculado en módulo Mecánicos)* | *(Definida al crear)* | Consulta de catálogo y órdenes asignadas, registro de diagnóstico técnico y avance de estado (`En Diagnóstico` → `En Reparación` → `Finalizada`). |
| **Cliente** (`client`) | *(Vinculado por correo al registro de Cliente)* | *(Definida al crear)* | Consulta de sus propios datos, vehículos e historial de órdenes de servicio. |

---

## 6. Documentación Técnica Adicional (`docs/`)

- [`docs/API_DOCS.md`](docs/API_DOCS.md) — Especificación completa de endpoints REST `/api/v1/...`, contratos JSON y códigos HTTP.
- [`docs/postman_collection.json`](docs/postman_collection.json) — Colección Postman v2.1 lista para importar y probar.
- [`docs/MANUAL_USUARIO.md`](docs/MANUAL_USUARIO.md) — Manual operativo por rol y guía de recuperación de cuenta.
- [`docs/ACTA_ENTREGA_Y_PRUEBAS.md`](docs/ACTA_ENTREGA_Y_PRUEBAS.md) — Reporte de pruebas E2E, matriz PT-001 a PT-018, auditoría UX/UI, hardening y checklist PaaS.
