# Despliegue en Servidor en la Nube (Staging / Producción PaaS) — Sprint 4

Configuración lista para desplegar el backend Laravel y la compilación Vite en plataformas **PaaS administradas (Railway o Render)** con **MySQL 8.4 dedicado** y acceso **HTTPS / TLS 1.3**.

---

## 1. Artefactos de Despliegue Creados

| Archivo | Propósito |
| :--- | :--- |
| `Dockerfile` | Imagen `php:8.4-cli` con extensiones `pdo_mysql`, `mbstring`, `intl`, `bcmath`, `zip`, `gd`, `opcache`, `pcntl`, Composer 2 y Node.js 22 para compilación de activos Vite (`npm run build`). |
| `start.sh` | Script de arranque: asegura permisos en `storage/` y `bootstrap/cache/`, genera `APP_KEY` si falta, ejecuta `config:cache`, `route:cache`, `view:cache`, `migrate --force`, seeding controlado (`RUN_SEEDERS=true`) y levanta el servidor en `0.0.0.0:${PORT:-8080}`. |
| `railway.json` | Configuración declarativa para Railway (`builder: DOCKERFILE`, `healthcheckPath: /health`, política de reinicio `ON_FAILURE`). |
| `render.yaml` | Blueprint declarativo para Render (`runtime: docker`, `healthCheckPath: /health` y variables de entorno de producción). |

---

## 2. Variables de Entorno Requeridas en Producción (`.env.example`)

```ini
APP_NAME="AutoTaller Pro"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://taller-automotriz-1.onrender.com
APP_TIMEZONE=America/Bogota

DB_CONNECTION=mysql
DB_HOST=<host-mysql-paas>
DB_PORT=3306
DB_DATABASE=<nombre-bd>
DB_USERNAME=<usuario-mysql>
DB_PASSWORD=<password-segura>

OPENAI_API_KEY=<clave-openai>
OPENAI_MODEL=gpt-4o
AI_TIMEOUT_SECONDS=30

TELESCOPE_ENABLED=false
RUN_SEEDERS=true
```

---

## 3. Seguridad y Observabilidad en Producción
- **Healthcheck Activo (`GET /health` y `GET /api/v1/health`):** Ejecuta `SELECT 1` contra MySQL 8.4 y comprueba escritura en `storage/framework`, retornando HTTP `200` (`healthy`) o `503` (`degraded`).
- **Proxies Confiables y HTTPS:** `$middleware->trustProxies(at: '*')` en `bootstrap/app.php` + `URL::forceScheme('https')` en `AppServiceProvider` garantizan URLs `https://` detrás del balanceador TLS del PaaS.
- **Laravel Telescope Deshabilitado:** Bloqueado mediante `TELESCOPE_ENABLED=false` y verificación programática `! $this->app->environment('local')` en `AppServiceProvider::register()`.

---

## 4. Pasos de Despliegue en Render / Railway
1. Crear nuevo proyecto en **Render** (o **Railway**) conectado al repositorio Git en la rama principal **`main`** (rama única consolidada en producción).
2. Provisionar un servicio gestionado **MySQL 8.4** dentro del mismo proyecto.
3. Configurar las variables de entorno en el panel del servicio web (sin incluir secretos en el código).
4. Ejecutar el despliegue: la plataforma construirá el `Dockerfile`, correrá `./start.sh` y verificará salud en `/health`.
5. Una vez inicializados roles y usuario administrador, cambiar `RUN_SEEDERS=false` para reinicios posteriores.

---

## 5. Entorno en Producción Verificado
- **URL Pública (HTTPS):** `https://taller-automotriz-1.onrender.com`
- **Healthcheck Activo:** `https://taller-automotriz-1.onrender.com/health` (`"status": "healthy"`, `"Connected to MySQL 8.4 database."`)
- **Rama de Despliegue:** `main`
