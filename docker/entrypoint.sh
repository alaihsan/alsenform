#!/bin/sh
# Dijalankan setiap kali sebuah layanan dari paket ini menyala.
set -e
cd /app

mkdir -p storage/app/private storage/app/public storage/app/backups \
    storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs

# Setelan email dari "php artisan mail:gmail" disimpan di sini, jadi tidak hilang saat diperbarui.
[ -e storage/app/private/mail.env ] || (umask 077 && : > storage/app/private/mail.env)

# Hanya web server yang memperbarui struktur database; layanan lain menunggunya (compose.yaml).
if [ "$1" = "frankenphp" ]; then
    php artisan migrate --force
fi

php artisan config:cache >/dev/null
php artisan route:cache >/dev/null
php artisan event:cache >/dev/null
[ "$1" != "frankenphp" ] || php artisan view:cache >/dev/null

# Komputer yang dimatikan setiap malam melewatkan jadwal backup, jadi disusul saat menyala.
case "$*" in
    *schedule:work*) (php artisan db:backup --if-older-than=20; php artisan files:backup) || true & ;;
esac

exec "$@"
