#!/bin/sh
set -e

# O Git não versiona estas pastas, e o Laravel precisa delas para funcionar.
mkdir -p \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/framework/testing \
    storage/logs \
    storage/app/public \
    storage/app/private \
    bootstrap/cache

# O Apache roda como www-data e o artisan (docker compose exec) como root:
# os dois precisam gravar em storage/ e bootstrap/cache/.
# Altera só as pastas, para não gerar mudança de permissão em arquivos versionados.
find storage bootstrap/cache -type d -exec chmod 777 {} +

chown www-data:www-data vendor

exec "$@"
