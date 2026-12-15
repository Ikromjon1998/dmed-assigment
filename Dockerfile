# FrankenPHP: a production-grade PHP application server in a single image.
# The same image runs the web server, the queue worker and the migrations.
FROM dunglas/frankenphp:1-php8.3

# pdo_pgsql - PostgreSQL; gd + exif - image decoding, WebP encoding and EXIF
# orientation; pcntl - graceful shutdown of the queue worker; zip - Composer.
RUN install-php-extensions pdo_pgsql gd exif pcntl zip opcache

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php.ini $PHP_INI_DIR/conf.d/zz-app.ini

WORKDIR /app

# Dependencies first: this layer is rebuilt only when the lock file changes.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist

COPY . .
RUN mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs bootstrap/cache \
    && composer dump-autoload --no-dev --optimize \
    && php artisan package:discover --ansi

# Plain HTTP on port 8000; without this FrankenPHP tries to set up HTTPS.
ENV SERVER_NAME=:8000
EXPOSE 8000
