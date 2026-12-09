#!/bin/sh
# Arranque del contenedor de la demo (Railway).
set -e
cd /app

# Las variables llegan en tiempo de ejecución (Railway), por eso la caché de
# configuración se arma aquí y no al construir la imagen.
php artisan config:cache
php artisan route:cache
php artisan view:cache

php artisan migrate --force

# Base nueva: se siembra la demo una sola vez. Después la reinicia el
# programador cada noche (demo:reset).
if [ "$(php artisan demo:empty)" = "si" ]; then
    php artisan db:seed --force
fi

# Cuentas por rol del servidor, solo si se definió CUENTAS_PASSWORD.
if [ -n "$CUENTAS_PASSWORD" ]; then
    php artisan db:seed --class=ServerAccountsSeeder --force
fi

# Programador de Laravel (reinicio nocturno de la demo) en segundo plano
php artisan schedule:work > /dev/null 2>&1 &

# PHP_CLI_SERVER_WORKERS permite atender varias peticiones a la vez: una
# lectura de ticket lenta no bloquea al resto de los visitantes.
exec php artisan serve --host=0.0.0.0 --port="${PORT:-8080}" --no-reload
