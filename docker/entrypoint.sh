#!/bin/sh
# Dijalankan setiap container start di Render. Free instance tidak punya shell / one-off job,
# jadi migrasi dan seeding awal dilakukan di sini.
set -e
cd /var/www/html

if [ -z "$APP_KEY" ]; then
    echo "ERROR: APP_KEY belum diisi. Buat dengan: php artisan key:generate --show" >&2
    exit 1
fi

# Filesystem Render bersifat sementara, jadi kredensial Firebase dikirim lewat env (base64).
if [ -n "$FIREBASE_CREDENTIALS_BASE64" ]; then
    mkdir -p storage/firebase
    printf '%s' "$FIREBASE_CREDENTIALS_BASE64" | base64 -d > storage/firebase/service-account.json
    chown www-data:www-data storage/firebase/service-account.json
    chmod 600 storage/firebase/service-account.json
    export FIREBASE_CREDENTIALS=/var/www/html/storage/firebase/service-account.json
fi

php artisan package:discover --ansi >/dev/null 2>&1 || true
php artisan config:cache

# Database bisa belum siap sesaat setelah start: coba beberapa kali.
n=0
until php artisan migrate --force; do
    n=$((n + 1))
    if [ "$n" -ge 8 ]; then
        echo "ERROR: migrasi gagal setelah $n percobaan. Periksa DB_HOST/DB_PORT/DB_DATABASE/DB_USERNAME/DB_PASSWORD." >&2
        exit 1
    fi
    echo "Migrasi gagal, mengulang dalam 5 detik ($n/8)..."
    sleep 5
done

if [ "$SEED_ON_BOOT" = "true" ]; then
    php artisan santapku:seed-if-empty
fi

chown -R www-data:www-data storage bootstrap/cache
exec apache2-foreground
