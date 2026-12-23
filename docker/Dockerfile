# Falcon Forms dalam satu paket: aplikasi, web server dengan HTTPS otomatis, penjadwal, dan
# Cloudflare Tunnel memakai image yang sama (lihat compose.yaml). Dibangun oleh ./install.sh.

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist --ignore-platform-reqs
COPY app app
COPY database database
RUN composer dump-autoload --no-dev --optimize --no-scripts --ignore-platform-reqs

FROM node:22-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY --from=vendor /app/vendor vendor
COPY vite.config.ts tailwind.config.js tsconfig.json ./
COPY public public
COPY resources resources
RUN npm run build

FROM cloudflare/cloudflared:2026.12.2 AS cloudflared

FROM dunglas/frankenphp:1-php8.4-trixie
RUN install-php-extensions pdo_pgsql gd zip intl pcntl opcache exif \
    && apt-get update \
    && apt-get install -y --no-install-recommends ffmpeg postgresql-client \
    && rm -rf /var/lib/apt/lists/*
COPY --from=cloudflared /usr/local/bin/cloudflared /usr/local/bin/cloudflared

WORKDIR /app
COPY . .
COPY --from=vendor /app/vendor vendor
COPY --from=assets /app/public/build public/build
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-falcon-forms.ini
COPY docker/Caddyfile /etc/caddy/Caddyfile

# The application runs as www-data and can only write its own data. Port 80 needs no privileges
# inside a container, so the web server gives up the one it came with.
RUN setcap -r /usr/local/bin/frankenphp \
    && chmod +x docker/entrypoint.sh \
    && mkdir -p storage/app/private storage/app/public storage/app/backups storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && ln -sfn ../storage/app/public public/storage \
    && ln -sfn storage/app/private/mail.env .env \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache /data /config

USER www-data
EXPOSE 80 443
ENTRYPOINT ["/app/docker/entrypoint.sh"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
