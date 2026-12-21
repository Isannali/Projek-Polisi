# Image PHP-FPM untuk aplikasi, worker antrean, dan scheduler (PRD bagian 13.1).
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
# Ekstensi gd dan zip dipasang di tahap runtime, bukan di image composer.
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction \
    --ignore-platform-req=ext-gd --ignore-platform-req=ext-zip
COPY . .
RUN composer dump-autoload --optimize --no-dev --ignore-platform-req=ext-gd --ignore-platform-req=ext-zip

FROM php:8.4-fpm-alpine
# pdo_pgsql untuk PostgreSQL; zip dan gd dibutuhkan PhpSpreadsheet (ekspor Excel). pcntl supaya worker antrean
# bisa menghentikan job yang melewati batas waktu dan berhenti rapi di antara job saat kontainernya diganti.
RUN apk add --no-cache postgresql-libs libzip libpng libjpeg-turbo freetype \
 && apk add --no-cache --virtual .build-deps postgresql-dev libzip-dev libpng-dev libjpeg-turbo-dev freetype-dev \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install pdo_pgsql zip gd pcntl \
 && apk del .build-deps

WORKDIR /var/www/html
COPY --from=vendor --chown=www-data:www-data /app /var/www/html
COPY infra/docker/php.ini /usr/local/etc/php/conf.d/senlert.ini
# Bawaan php-fpm hanya 5 pekerja: lima permintaan lambat sudah membuat semua pengguna menunggu.
# 20 pekerja x memory_limit 256M masih muat di RAM server 8 GB (tanpa swap); naikkan hanya bila RAM ditambah.
RUN printf '[www]\npm = dynamic\npm.max_children = 20\npm.start_servers = 4\npm.min_spare_servers = 2\npm.max_spare_servers = 6\npm.max_requests = 500\n' \
    > /usr/local/etc/php-fpm.d/zz-senlert.conf
RUN mkdir -p storage/fonts storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache

USER www-data
EXPOSE 9000
# Cache config dan rute dibuat saat kontainer mulai, karena nilainya datang dari env waktu jalan, bukan waktu build.
# Bila gagal, aplikasi tetap jalan tanpa cache. Keluarannya ke stderr supaya keluaran perintah artisan tetap bersih.
ENTRYPOINT ["sh", "-c", "{ php artisan config:cache && php artisan route:cache; } >&2 || echo 'Cache config atau rute gagal dibuat; aplikasi jalan tanpa cache.' >&2; exec \"$@\"", "mulai"]
CMD ["php-fpm"]
