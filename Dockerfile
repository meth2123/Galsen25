FROM serversideup/php:8.3-fpm-nginx
USER root
RUN install-php-extensions pdo_pgsql bcmath intl zip
USER www-data
COPY --chown=www-data:www-data . /var/www/html
RUN composer install --no-dev --optimize-autoloader --no-interaction
ENV PHP_OPCACHE_ENABLE=1 PHP_FPM_PM_MAX_CHILDREN=6
