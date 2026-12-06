# Imagen única para la demo en Railway: el front (React) se compila y se sirve
# desde Laravel en el mismo dominio que la API, así la sesión por cookie de
# Sanctum funciona sin CORS ni cookies de terceros.

# ── 1. Front ─────────────────────────────────────────────────────────────
FROM node:22-alpine AS front
WORKDIR /front
COPY Front-end/package.json Front-end/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY Front-end/ ./
# VITE_API_URL vacío = rutas relativas (/api/...). VITE_DEMO_MODE muestra las
# cuentas de demostración y el ticket de ejemplo.
ARG VITE_DEMO_MODE=true
ENV VITE_DEMO_MODE=${VITE_DEMO_MODE} VITE_API_URL=
RUN npx vite build

# ── 2. Dependencias PHP ──────────────────────────────────────────────────
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

# ── 3. Imagen final ──────────────────────────────────────────────────────
FROM php:8.4-cli
RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev unzip \
    && docker-php-ext-install pdo_mysql zip pcntl opcache \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /app
COPY --from=vendor /app /app
COPY --from=front /front/dist/ /app/public/
# index.html de Vite pasa a spa.html: routes/web.php lo sirve para cualquier
# ruta del front (/inventory, /supplier-notes, ...)
RUN mv public/index.html public/spa.html \
    && rm -rf Front-end tests \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr PHP_CLI_SERVER_WORKERS=4
EXPOSE 8080
CMD ["sh", "/app/docker/start.sh"]
