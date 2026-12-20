#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

[[ -f .env ]] || cp .env.example .env

fill_if_empty() {
  local key=$1 value=$2 tmp
  if ! grep -q "^${key}=" .env; then
    printf '%s=%s\n' "$key" "$value" >> .env
  elif grep -q "^${key}=$" .env; then
    tmp=$(mktemp)
    awk -v key="$key" -v value="$value" '$0 == key "=" { print key "=" value; next } { print }' .env > "$tmp"
    cat "$tmp" > .env
    rm -f "$tmp"
  fi
}

fill_if_empty APP_KEY "base64:$(openssl rand -base64 32)"
fill_if_empty MASTER_PASSWORD "$(openssl rand -hex 12)"
fill_if_empty ADMIN_PASSWORD "$(openssl rand -hex 12)"
