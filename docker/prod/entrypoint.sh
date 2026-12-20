#!/bin/sh
# Entrada do container de produção.
# Ao subir o site (apache2-foreground): confere a configuração, espera o banco, aplica as
# migrations, cria os dois masters (MASTER_PASSWORD) e gera os caches do Laravel.
# Outros comandos (ex.: php artisan ...) rodam direto.
set -e
cd /var/www/html

# O volume de storage nasce vazio na primeira subida.
mkdir -p \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    storage/app/public \
    storage/app/private \
    bootstrap/cache

if [ "$1" != "apache2-foreground" ]; then
    exec "$@"
fi

if [ -z "$APP_KEY" ]; then
    echo "ERRO: APP_KEY vazia. Gere uma com:" >&2
    echo "  docker run --rm php:8.2-cli php -r \"echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;\"" >&2
    echo "e coloque o valor em APP_KEY (no Coolify: Environment Variables)." >&2
    exit 1
fi

# Lista de pacotes do Laravel (o composer rodou sem scripts no build).
php artisan package:discover --ansi

echo "Aguardando o banco de dados em ${DB_HOST}:${DB_PORT:-3306}..."
tries=0
until php -r '
    try {
        new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT") ?: 3306).";dbname=".getenv("DB_DATABASE"),
            getenv("DB_USERNAME"), getenv("DB_PASSWORD"), [PDO::ATTR_TIMEOUT => 3]);
    } catch (Throwable $e) { exit(1); }
' 2>/dev/null; do
    tries=$((tries + 1))
    if [ "$tries" -ge 60 ]; then
        echo "ERRO: o banco não respondeu em 2 minutos. Confira DB_HOST, DB_DATABASE, DB_USERNAME e DB_PASSWORD." >&2
        exit 1
    fi
    sleep 2
done

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force --no-interaction
    # Cria os dois masters de config/linkvideo.php com MASTER_PASSWORD, só os que ainda não existem.
    # Senha trocada depois pelo sistema não é sobrescrita.
    php artisan db:seed --force --no-interaction
fi

php artisan optimize --no-interaction

chown -R www-data:www-data storage bootstrap/cache

exec "$@"
