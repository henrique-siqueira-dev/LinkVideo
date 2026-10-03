#!/usr/bin/env bash
# Monta o pacote de publicação em deploy/dist/:
#   ENVIAR-POR-FTP/linkvideo/  -> arrastar para dentro de www/sistemas/ no servidor
#                                 (pasta pública + subpasta do sistema com nome aleatório e .env)
#   linkvideo-instalacao.sql   -> importar no banco vazio pelo phpMyAdmin (só na 1ª instalação)
#   ATUALIZACAO/linkvideo/     -> só os arquivos que mudaram desde a última publicação (arrastar por cima)
#   ATUALIZACAO/banco.sql      -> tabelas novas desde a última publicação (importar no phpMyAdmin)
#
# A comparação é feita com deploy/servidor/ (retrato do que está no servidor). Depois de
# enviar a atualização, rode: bash scripts/marcar-publicado.sh
#
# O .env de produção fica guardado em deploy/producao.env e é reaproveitado a cada pacote.
# Uso: bash scripts/gerar-pacote-deploy.sh   (MySQL do XAMPP ligado)
set -euo pipefail
cd "$(dirname "$0")/.."

PHP="${PHP:-/Applications/XAMPP/xamppfiles/bin/php}"
COMPOSER="${COMPOSER_PHAR:-$HOME/bin/composer.phar}"
DIST="deploy/dist"
NAME_FILE="deploy/.pasta-sistema"
MASTER_ENV="deploy/producao.env"
BUILD="$(mktemp -d)"
trap 'rm -rf "$BUILD"' EXIT

# nome aleatório e fixo da subpasta do sistema (mantido entre atualizações)
[[ -f "$NAME_FILE" ]] || echo "sistema-$(openssl rand -hex 12)" > "$NAME_FILE"
SYS="$(cat "$NAME_FILE")"
OUT="$DIST/ENVIAR-POR-FTP/linkvideo"

# se o .env do último pacote foi editado (dados do banco), guarda como o principal
if [[ -f "$OUT/$SYS/.env" && ( ! -f "$MASTER_ENV" || "$OUT/$SYS/.env" -nt "$MASTER_ENV" ) ]]; then
  cp "$OUT/$SYS/.env" "$MASTER_ENV"
fi
if [[ ! -f "$MASTER_ENV" ]]; then
  APP_KEY="$("$PHP" artisan key:generate --show --no-interaction)"
  sed "s#^APP_KEY=.*#APP_KEY=${APP_KEY}#" .env.production.example > "$MASTER_ENV"
fi

echo "1/4 Compilando CSS/JS..."
npm run build --silent >/dev/null

echo "2/4 Copiando o projeto..."
rsync -a ./ "$BUILD/sistema/" \
  --exclude='.git/' --exclude='.claude/' --exclude='node_modules/' --exclude='tests/' \
  --exclude='deploy/' --exclude='scripts/' --exclude='database/sql/' --exclude='database/database.sqlite' \
  --exclude='.env' --exclude='.env.*' --exclude='.phpunit*' --exclude='phpunit.xml' \
  --exclude='public/hot' --exclude='public/storage' \
  --exclude='storage/logs/*.log' --exclude='storage/framework/sessions/*' --exclude='storage/framework/views/*' \
  --exclude='storage/framework/cache/data/*' --exclude='storage/framework/testing/' --exclude='storage/app/private/*/' --exclude='storage/app/public/*/' \
  --exclude='bootstrap/cache/*.php' --exclude='.DS_Store'

echo "3/4 Removendo dependências de desenvolvimento..."
(cd "$BUILD/sistema" && "$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --quiet)
printf 'Require all denied\n' > "$BUILD/sistema/.htaccess"

echo "4/4 Montando a pasta para o FTP e o SQL de instalação..."
# retrato do que já está no servidor: base para a pasta ATUALIZACAO
PREV=""
[[ -d "deploy/servidor/$SYS" ]] && PREV="deploy/servidor"
rm -rf "$DIST" && mkdir -p "$DIST/ENVIAR-POR-FTP"
mv "$BUILD/sistema/public" "$OUT"
sed "s#__PASTA_SISTEMA__#${SYS}#g" deploy/pasta-publica/index.php > "$OUT/index.php"
mv "$BUILD/sistema" "$OUT/$SYS"
cp "$MASTER_ENV" "$OUT/$SYS/.env"
touch -r "$MASTER_ENV" "$OUT/$SYS/.env"

bash scripts/gerar-sql-instalacao.sh >/dev/null
cp database/sql/linkvideo-instalacao.sql "$DIST/"

if [[ -n "$PREV" ]]; then
  UPD="$DIST/ATUALIZACAO"
  mkdir -p "$UPD/linkvideo"
  PREV_ABS="$(cd "$PREV" && pwd)"
  # só conteúdo (ignora permissões/datas); o .env do servidor nunca é sobrescrito por aqui
  rsync -r --links --checksum --exclude="/$SYS/.env" --exclude="/$SYS/package-lock.json" \
    --compare-dest="$PREV_ABS/" "$OUT/" "$UPD/linkvideo/"
  find "$UPD/linkvideo" -type d -empty -delete 2>/dev/null || true
  mkdir -p "$UPD/linkvideo"

  # migrations novas: gera o SQL das tabelas criadas desde o pacote anterior
  NEW_MIGS=()
  for f in database/migrations/*.php; do
    [[ -f "$PREV/$SYS/$f" ]] || NEW_MIGS+=("$(basename "$f" .php)")
  done
  if (( ${#NEW_MIGS[@]} )); then
    BIN="/Applications/XAMPP/xamppfiles/bin"; MY=("$BIN/mysql" -h 127.0.0.1 -u root)
    "${MY[@]}" -e "DROP DATABASE IF EXISTS lv_upd_old; DROP DATABASE IF EXISTS lv_upd_new; CREATE DATABASE lv_upd_old; CREATE DATABASE lv_upd_new;"
    for db in old new; do
      if [[ $db == old ]]; then
        for f in "$PREV/$SYS"/database/migrations/*.php; do
          DB_DATABASE="lv_upd_old" DB_HOST=127.0.0.1 DB_USERNAME=root DB_PASSWORD= "$PHP" artisan migrate --force -q --path="database/migrations/$(basename "$f")"
        done
      else
        DB_DATABASE="lv_upd_new" DB_HOST=127.0.0.1 DB_USERNAME=root DB_PASSWORD= "$PHP" artisan migrate --force -q
      fi
    done
    NEW_TABLES=$(comm -13 <("${MY[@]}" -N -e "SHOW TABLES" lv_upd_old | sort) <("${MY[@]}" -N -e "SHOW TABLES" lv_upd_new | sort))
    {
      echo "-- linkVideo: atualização do banco (gerado em $(date '+%d/%m/%Y %H:%M'))"
      echo "-- Como usar: phpMyAdmin > selecione o banco do sistema > Importar."
      echo "-- Pode ser importado mais de uma vez sem problema."
      echo
      if [[ -n "$NEW_TABLES" ]]; then
        # CREATE TABLE IF NOT EXISTS: pode importar de novo sem apagar dados
        "$BIN/mysqldump" -h 127.0.0.1 -u root --no-data --skip-dump-date --no-tablespaces --skip-add-drop-table lv_upd_new $NEW_TABLES \
          | sed -E 's/^CREATE TABLE `/CREATE TABLE IF NOT EXISTS `/; s/ AUTO_INCREMENT=[0-9]+//'
      fi
      for m in "${NEW_MIGS[@]}"; do
        echo "INSERT INTO \`migrations\` (\`migration\`, \`batch\`) SELECT * FROM (SELECT '$m' AS m, COALESCE(MAX(\`batch\`), 0) + 1 AS b FROM \`migrations\`) AS nova WHERE NOT EXISTS (SELECT 1 FROM \`migrations\` WHERE \`migration\` = '$m');"
      done
    } > "$UPD/banco.sql"
    "${MY[@]}" -e "DROP DATABASE lv_upd_old; DROP DATABASE lv_upd_new;"
    [[ -n "$NEW_TABLES" ]] || echo "ATENÇÃO: há migrations novas que não criam tabelas; confira $UPD/banco.sql manualmente."
  fi
  echo "Atualização: $UPD ($(find "$UPD/linkvideo" -type f | wc -l | tr -d ' ') arquivos alterados)"
fi

echo
echo "Pronto: $OUT ($(find "$OUT" -type f | wc -l | tr -d ' ') arquivos)"
if grep -qE '^DB_(DATABASE|USERNAME|PASSWORD)=<' "$OUT/$SYS/.env"; then
  echo "ATENÇÃO: preencha DB_DATABASE, DB_USERNAME e DB_PASSWORD em $OUT/$SYS/.env"
fi
