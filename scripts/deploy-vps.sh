#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
domain=${1:-}
if [ -z "$domain" ] || ! echo "$domain" | grep -Eq '^[A-Za-z0-9][A-Za-z0-9.-]+\.[A-Za-z]{2,}$'; then
    echo 'Cara pakai: sh scripts/deploy-vps.sh gudang.domainanda.com' >&2
    exit 1
fi
command -v docker >/dev/null || { echo 'Pasang Docker Engine dan Compose pada VPS terlebih dahulu.' >&2; exit 1; }
docker compose version >/dev/null
command -v openssl >/dev/null || { echo 'OpenSSL diperlukan untuk membuat kunci aplikasi.' >&2; exit 1; }
first_install=false
if [ ! -f .env.deploy ]; then
    umask 077
    cp deploy/.env.example .env.deploy
    app_key=$(openssl rand -base64 32)
    db_password=$(openssl rand -hex 24)
    root_password=$(openssl rand -hex 24)
    sed -i "s|^APP_DOMAIN=.*|APP_DOMAIN=$domain|;s|^APP_URL=.*|APP_URL=https://$domain|;s|^APP_KEY=.*|APP_KEY=base64:$app_key|;s|^DB_PASSWORD=.*|DB_PASSWORD=$db_password|;s|^DB_ROOT_PASSWORD=.*|DB_ROOT_PASSWORD=$root_password|" .env.deploy
    first_install=true
fi
compose() { docker compose --env-file .env.deploy "$@"; }
compose config --quiet
compose up -d --build
compose exec -T app php artisan migrate --force
if [ "$first_install" = true ]; then
    compose exec -T app php artisan db:seed --force
fi
echo 'Aplikasi dan pembaca nota terpasang dalam satu proyek. Unduhan pertama model sekitar 1,93 GB.'
echo 'Buat akun pemilik pada pemasangan baru: docker compose --env-file .env.deploy exec app php artisan warehouse:owner'
echo 'Periksa status: docker compose --env-file .env.deploy ps'
