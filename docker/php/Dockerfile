# Development image. A production image (code copied in, composer install --no-dev,
# config/route cache) comes in the hardening milestone.
FROM serversideup/php:8.4-fpm-nginx

USER root
RUN install-php-extensions intl gd exif pdo_pgsql redis
USER www-data
