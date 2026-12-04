#!/usr/bin/env bash
set -e

echo "[AutoTaller Pro] Iniciando preparación de entorno PaaS..."

# Asegurar directorios y permisos de escritura en storage
mkdir -p storage/framework/cache/data \
         storage/framework/sessions \
         storage/framework/views \
         storage/logs \
         bootstrap/cache
chmod -R 775 storage bootstrap/cache

# Si se usa SQLite en arranque rápido PaaS, asegurar que el archivo exista
if [ "${DB_CONNECTION:-}" = "sqlite" ] && [ -n "${DB_DATABASE:-}" ]; then
  mkdir -p "$(dirname "${DB_DATABASE}")"
  touch "${DB_DATABASE}"
fi

# Evitar dependencia de tabla sessions/cache si no existen en migraciones
export SESSION_DRIVER="${SESSION_DRIVER:-file}"
export CACHE_STORE="${CACHE_STORE:-file}"

# Generar APP_KEY en memoria si no está definida en el entorno PaaS
if [ -z "${APP_KEY:-}" ]; then
  echo "[AutoTaller Pro] Generando APP_KEY..."
  export APP_KEY="$(php artisan key:generate --show)"
fi

# Optimización de cachés de configuración, rutas y vistas para producción
echo "[AutoTaller Pro] Cacheando configuración y rutas..."
php artisan config:cache
php artisan route:cache
if [ -d "resources/views" ]; then
  php artisan view:cache
fi

# Migraciones de base de datos MySQL 8.4 (InnoDB)
echo "[AutoTaller Pro] Ejecutando migraciones..."
php artisan migrate --force

# Seeding inicial controlado (solo si RUN_SEEDERS=true; los seeders son idempotentes)
if [ "${RUN_SEEDERS:-false}" = "true" ]; then
  echo "[AutoTaller Pro] Ejecutando seeders iniciales..."
  php artisan db:seed --force
fi

echo "[AutoTaller Pro] Servidor HTTP escuchando en 0.0.0.0:${PORT:-8080}..."
exec php artisan serve --host=0.0.0.0 --port="${PORT:-8080}"
