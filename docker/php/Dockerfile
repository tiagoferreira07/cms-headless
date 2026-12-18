# Development image (the code is mounted from your computer). The production image is
# docker/production/Dockerfile (docker-compose.production.yml).
FROM serversideup/php:8.4-fpm-nginx

USER root
RUN install-php-extensions intl gd exif pdo_pgsql redis
USER www-data
