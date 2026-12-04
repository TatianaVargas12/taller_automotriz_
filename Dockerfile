# Dockerfile - Producción PaaS (Railway / Render)
# Sistema de Gestión Integral de Talleres Automotrices & Asistente IA
FROM php:8.4-cli

ARG NODE_MAJOR=22

# Instalar dependencias del sistema y extensiones PHP requeridas por Laravel 12/13 & MySQL 8.4
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    curl \
    unzip \
    libicu-dev \
    libonig-dev \
    libzip-dev \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    default-mysql-client \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        mbstring \
        intl \
        bcmath \
        zip \
        gd \
        opcache \
        pcntl \
    && rm -rf /var/lib/apt/lists/*

# Instalar Node.js para compilar activos frontend (Vite) si aplica
RUN curl -fsSL https://deb.nodesource.com/setup_${NODE_MAJOR}.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && rm -rf /var/lib/apt/lists/*

# Instalar Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Copiar manifiestos primero para aprovechar caché de capas Docker
COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-scripts

# Copiar el código de la aplicación
COPY . .

# Compilar frontend Vite si existe package.json y copiar activos compilados a public/
RUN if [ -f package-lock.json ]; then npm ci --legacy-peer-deps --no-audit --no-fund && npm run build; elif [ -f package.json ]; then npm install --legacy-peer-deps --no-audit --no-fund && npm run build; fi \
    && if [ -d dist ]; then mkdir -p public/assets && cp -r dist/assets/* public/assets/ 2>/dev/null || true; cp dist/index.html public/app.html; fi

# Ejecutar descubrimiento de paquetes y asegurar permisos en storage y cache
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache \
    && chmod +x start.sh \
    && composer dump-autoload --optimize

ENV APP_ENV=production
ENV APP_DEBUG=false
ENV SESSION_DRIVER=file
ENV CACHE_STORE=file
ENV PORT=8080

EXPOSE 8080

CMD ["./start.sh"]
