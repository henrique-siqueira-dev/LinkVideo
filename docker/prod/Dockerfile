FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN npx vite build

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-scripts

FROM php:8.2-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql zip gd exif bcmath opcache \
    && a2enmod rewrite headers \
    && printf 'Listen 8080\n' > /etc/apache2/ports.conf

COPY docker/prod/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/prod/php.ini /usr/local/etc/php/conf.d/zz-linkvideo.ini
COPY docker/prod/entrypoint.sh /usr/local/bin/linkvideo-entrypoint
RUN sed -i 's/\r$//' /usr/local/bin/linkvideo-entrypoint \
    && chmod +x /usr/local/bin/linkvideo-entrypoint \
    && printf 'ServerName localhost\nServerTokens Prod\nServerSignature Off\n' > /etc/apache2/conf-enabled/zz-linkvideo.conf

WORKDIR /var/www/html
COPY --from=vendor --chown=www-data:www-data /app /var/www/html
COPY --from=assets --chown=www-data:www-data /app/public/build /var/www/html/public/build

ENTRYPOINT ["linkvideo-entrypoint"]
CMD ["apache2-foreground"]
