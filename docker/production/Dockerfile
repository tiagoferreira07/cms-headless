# Production image of one client's CMS: the code, the PHP packages without the development ones, the built panel
# and site (public/build) and pg_dump 17 for the backups (cms:backup). The same image runs the site, the queue worker
# and the scheduler (docker-compose.production.yml). Build it from the project folder:
#
#   docker build -f docker/production/Dockerfile -t padaria-central .
#
# Nothing secret goes into the image: the .env values come from the server when the container starts.

# 1. The panel and the site's CSS and JS (public/build).
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# 2. The PHP packages, without the development ones (tests, Pint, Boost).
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative --no-scripts

# 3. The image that runs.
FROM serversideup/php:8.4-fpm-nginx

USER root
RUN install-php-extensions intl gd exif pdo_pgsql redis

# pg_dump of the same major version as the database (PostgreSQL 17), from the PostgreSQL project's own packages:
# Debian's is older and refuses to copy a newer server. INSTALL_PG_CLIENT=false skips it (no backups in the image).
ARG INSTALL_PG_CLIENT=true
RUN if [ "$INSTALL_PG_CLIENT" = "true" ]; then \
        apt-get update && apt-get install -y --no-install-recommends ca-certificates curl \
        && install -d /usr/share/postgresql-common/pgdg \
        && curl -fsSL -o /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc https://www.postgresql.org/media/keys/ACCC4CF8.asc \
        && echo "deb [signed-by=/usr/share/postgresql-common/pgdg/apt.postgresql.org.asc] https://apt.postgresql.org/pub/repos/apt $(. /etc/os-release && echo "$VERSION_CODENAME")-pgdg main" > /etc/apt/sources.list.d/pgdg.list \
        && apt-get update && apt-get install -y --no-install-recommends postgresql-client-17 \
        && rm -rf /var/lib/apt/lists/*; \
    fi

# On every start of the site's container (AUTORUN_ENABLED=true there): storage:link, migrations and the
# config/route/view caches. Production settings of PHP: OPcache on; uploads up to the 20 MB of the slideshow videos.
ENV PHP_OPCACHE_ENABLE=1 \
    PHP_UPLOAD_MAX_FILE_SIZE=25M \
    PHP_POST_MAX_SIZE=26M \
    AUTORUN_LARAVEL_MIGRATION_ISOLATION=false \
    APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    CMS_PG_DUMP=/usr/lib/postgresql/17/bin/pg_dump

COPY --chown=www-data:www-data --from=vendor /app /var/www/html
COPY --chown=www-data:www-data --from=assets /app/public/build /var/www/html/public/build

USER www-data
RUN php artisan package:discover --ansi \
    && rm -f bootstrap/cache/config.php bootstrap/cache/routes-v7.php

# The site answers on 8080 (put a proxy with HTTPS in front, or SSL_MODE). Uploaded files and backups live in
# storage/app: keep that folder in a volume, or they are lost when the container is replaced.
VOLUME ["/var/www/html/storage/app"]
EXPOSE 8080
