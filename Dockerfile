# Stage 1: Build frontend assets with Node 22 (required by Vite 8)
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js postcss.config.js ./
COPY resources ./resources
RUN npm run build

# Stage 2: PHP 8.4 FPM + Nginx runtime
FROM php:8.4-fpm

# Install Nginx
RUN apt-get update \
    && apt-get install -y --no-install-recommends nginx \
    && rm -rf /var/lib/apt/lists/* \
    && rm -f /etc/nginx/sites-enabled/default

# Install PHP extensions required by Laravel, MySQL/PostgreSQL, and image uploads
COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql pdo_pgsql gd zip bcmath exif pcntl opcache intl

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Apply Nginx, PHP-FPM, and PHP upload config
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-foundu.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/foundu.ini

WORKDIR /var/www/html

# Install PHP dependencies first for better layer caching
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

# Copy application source and built frontend assets
COPY . .
COPY --from=assets /app/public/build ./public/build

# Finish Composer autoload & package discovery
RUN composer dump-autoload --no-dev --optimize --no-interaction

# Copy startup script and ensure Unix LF line endings
COPY docker/start.sh /usr/local/bin/start.sh
RUN sed -i 's/\r$//' /usr/local/bin/start.sh && chmod +x /usr/local/bin/start.sh

# Ensure writable directories exist
RUN mkdir -p \
        storage/framework/sessions \
        storage/framework/views \
        storage/framework/cache \
        storage/logs \
        storage/app/public \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 8080

CMD ["/usr/local/bin/start.sh"]
