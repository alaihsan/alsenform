#!/usr/bin/env bash
#
# Memasang Falcon Forms beserta semua layanannya (web server, database, penjadwal, HTTPS, dan
# Cloudflare Tunnel) di komputer ini. Aman dijalankan lagi kapan saja: data tidak disentuh, dan
# aplikasi diperbarui ke versi di folder ini.
#
#   ./install.sh               pasang, atau perbarui
#   ./install.sh --port 8080   pakai port lain untuk alamat lokal
#   ./install.sh --stop        matikan (data tetap ada)

set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"

ENV_FILE="docker/.env"
PORT=""
IS_STOPPING=false

say() { printf '\n\033[1m%s\033[0m\n' "$1"; }
fail() { printf '\n\033[31m%s\033[0m\n' "$1" >&2; exit 1; }

while [ $# -gt 0 ]; do
    case "$1" in
        --port) PORT="${2:-}"; shift 2 || fail "Tulis nomor portnya, misalnya: ./install.sh --port 8080" ;;
        --stop) IS_STOPPING=true; shift ;;
        -h | --help) sed -n '3,9p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
        *) fail "Pilihan tidak dikenal: $1. Lihat ./install.sh --help" ;;
    esac
done

case "$PORT" in
    *[!0-9]*) fail "Port harus berupa angka." ;;
esac

# --- Docker ---------------------------------------------------------------------------------------

DOCKER="docker"

require_docker() {
    if ! command -v docker >/dev/null 2>&1; then
        if [ "$(uname -s)" = "Darwin" ]; then
            fail "Docker belum ada. Pasang Docker Desktop dari https://www.docker.com/products/docker-desktop, buka sekali, lalu jalankan lagi ./install.sh"
        fi

        [ -t 0 ] || fail "Docker belum ada. Pasang dulu: https://docs.docker.com/engine/install/"
        printf 'Docker belum ada di komputer ini. Pasang sekarang dari get.docker.com? [y/T] '
        read -r answer
        case "$answer" in
            y | Y | ya | Ya) curl -fsSL https://get.docker.com | sudo sh ;;
            *) fail "Pemasangan dihentikan. Pasang Docker, lalu jalankan lagi ./install.sh" ;;
        esac
    fi

    if ! docker info >/dev/null 2>&1; then
        if [ "$(uname -s)" != "Darwin" ] && command -v sudo >/dev/null 2>&1 && sudo docker info >/dev/null 2>&1; then
            DOCKER="sudo docker"
        else
            fail "Docker belum menyala. Buka Docker Desktop (atau: sudo systemctl start docker), lalu jalankan lagi ./install.sh"
        fi
    fi

    $DOCKER compose version >/dev/null 2>&1 || fail "Docker Compose belum ada. Perbarui Docker, lalu jalankan lagi ./install.sh"
}

compose() { $DOCKER compose --env-file "$ENV_FILE" -f docker/compose.yaml "$@"; }

# --- docker/.env ----------------------------------------------------------------------------------

saved() { [ -f "$ENV_FILE" ] && sed -n "s/^$1=//p" "$ENV_FILE" | tail -n 1 || true; }

save() {
    local rest=""
    [ -f "$ENV_FILE" ] && rest="$(grep -v "^$1=" "$ENV_FILE" || true)"
    (umask 077 && printf '%s\n' ${rest:+"$rest"} "$1=$2" >"$ENV_FILE.new")
    mv "$ENV_FILE.new" "$ENV_FILE"
}

random_base64() { head -c "$1" /dev/urandom | base64 | tr -d '\n'; }
random_hex() { head -c "$1" /dev/urandom | od -An -tx1 | tr -d ' \n'; }

# --- Jaringan -------------------------------------------------------------------------------------

# Alamat IP komputer ini di jaringan lokal, dipisah koma; yang dipakai ke router lebih dulu.
lan_addresses() {
    {
        if [ "$(uname -s)" = "Darwin" ]; then
            local main
            main="$(route -n get default 2>/dev/null | awk '/interface:/ { print $2 }')"
            [ -n "$main" ] && ipconfig getifaddr "$main" 2>/dev/null
            for card in en0 en1 en2 en3 en4 en5; do ipconfig getifaddr "$card" 2>/dev/null; done
        elif ! command -v ip >/dev/null 2>&1; then
            hostname -I 2>/dev/null | awk '{ print $1 }'
        else
            ip -4 route get 1.1.1.1 2>/dev/null | sed -n 's/.* src \([0-9.]*\).*/\1/p'
            ip -4 -o addr show scope global 2>/dev/null |
                awk '$2 !~ /^(docker|br-|veth|virbr|vmnet|vboxnet|tun|tap)/ { split($4, part, "/"); print part[1] }'
        fi
    } | awk 'NF && !seen[$0]++' | paste -sd, -
}

# Juga di alamat jaringan: ada web server yang hanya memakai port 80 di sana.
is_port_free() {
    local address
    for address in 127.0.0.1 $(lan_addresses | tr ',' ' '); do
        if (exec 3<>"/dev/tcp/$address/$1") 2>/dev/null; then
            return 1
        fi
    done
}

first_free_port() {
    for candidate in "$@"; do
        if is_port_free "$candidate"; then
            echo "$candidate"
            return
        fi
    done
    fail "Port $* semuanya dipakai program lain. Pilih port sendiri: ./install.sh --port 8080"
}

# --- Mulai ----------------------------------------------------------------------------------------

require_docker

if $IS_STOPPING; then
    [ -f "$ENV_FILE" ] || fail "Falcon Forms belum dipasang di folder ini."
    compose stop
    say "Falcon Forms dimatikan. Nyalakan lagi dengan ./install.sh"
    exit 0
fi

# Kunci dan kata sandi dibuat sekali, lalu dipakai terus: tanpa keduanya data lama tidak terbaca.
if [ -z "$(saved APP_KEY)" ] || [ -z "$(saved DB_PASSWORD)" ]; then
    if $DOCKER volume inspect falcon-forms_database >/dev/null 2>&1; then
        fail "Data Falcon Forms sudah ada di Docker, tetapi $ENV_FILE yang berisi kuncinya hilang. Kembalikan berkas itu dari folder pemasangan sebelumnya, lalu jalankan lagi."
    fi
    save APP_KEY "base64:$(random_base64 32)"
    save DB_PASSWORD "$(random_hex 24)"
fi

# Port tetap sama setiap kali diperbarui, supaya alamat yang sudah dibagikan tidak berubah.
IS_RUNNING=false
[ -n "$(compose ps --quiet web 2>/dev/null || true)" ] && IS_RUNNING=true

if [ -n "$PORT" ]; then
    if [ "$PORT" != "$(saved HTTP_PORT)" ] || ! $IS_RUNNING; then
        is_port_free "$PORT" || fail "Port $PORT dipakai program lain. Pilih port lain."
    fi
    save HTTP_PORT "$PORT"
elif [ -z "$(saved HTTP_PORT)" ]; then
    CHOSEN_PORT="$(first_free_port 80 2026 8080 8088)"
    save HTTP_PORT "$CHOSEN_PORT"
fi

# Port 443 diperiksa lagi selama belum didapat: mungkin program lain di sana sudah dimatikan.
if [ "$(saved HTTPS_PORT)" != "443" ] && is_port_free 443; then
    save HTTPS_PORT 443
elif [ -z "$(saved HTTPS_PORT)" ]; then
    CHOSEN_PORT="$(first_free_port 2443 8443 8444)"
    save HTTPS_PORT "$CHOSEN_PORT"
fi

if [ "$(saved HTTP_PORT)" = "80" ] && [ "$(saved HTTPS_PORT)" = "443" ]; then
    save PUBLIC_PORTS true
else
    save PUBLIC_PORTS false
fi

save LAN_ADDRESSES "$(lan_addresses)"

say "Menyiapkan aplikasi. Pertama kali butuh beberapa menit dan koneksi internet."
compose build web

if $IS_RUNNING; then
    say "Membuat backup sebelum memperbarui"
    compose exec -T web php artisan db:backup || printf 'Backup gagal dibuat. Pembaruan tetap dilanjutkan.\n'
fi

say "Menyalakan layanan"
if ! compose up --detach --wait --remove-orphans; then
    compose logs --tail 40 web db || true
    fail "Ada layanan yang belum menyala. Lihat pesan di atas, lalu jalankan lagi ./install.sh"
fi

say "Falcon Forms menyala"
compose exec -T web php artisan app:setup-link

URL="$(compose exec -T web php artisan app:setup-link --only-url | tr -d '\r')"
if [ -t 1 ]; then
    if command -v open >/dev/null 2>&1; then
        open "$URL" || true
    elif command -v xdg-open >/dev/null 2>&1 && [ -n "${DISPLAY:-}${WAYLAND_DISPLAY:-}" ]; then
        xdg-open "$URL" >/dev/null 2>&1 || true
    fi
fi
