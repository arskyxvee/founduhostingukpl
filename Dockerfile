# Stage 1: Build frontend assets with Node 22 (required by Vite 8)
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js postcss.config.js ./
COPY resources ./resources
RUN npm run build

# Stage 2: PHP 8.4 + Apache runtime
FROM php:8.4-apache

# Install PHP extensions required by Laravel, MySQL/PostgreSQL, and image uploads
COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql pdo_pgsql gd zip bcmath exif pcntl opcache intl

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Enable Apache mod_rewrite & headers, ensure only mpm_prefork is loaded for mod_php
RUN a2dismod mpm_event mpm_worker || true \
    && a2enmod mpm_prefork rewrite headers \
    && echo "ServerName localhost" >> /etc/apache2/apache2.conf

COPY docker/000-default.conf /etc/apache2/sites-available/000-default.conf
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
