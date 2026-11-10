# composer.json exige PHP ^8.2. Usar a versão mínima evita depender, sem perceber,
# de recursos que a hospedagem pode não ter.
FROM php:8.2-apache

# gd + exif: versão leve da capa (App\Support\CoverImage), inclusive fotos de celular giradas.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git unzip mariadb-client \
        libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql zip gd exif bcmath opcache \
    && a2enmod rewrite headers

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

COPY site.conf /etc/apache2/sites-available/000-default.conf
COPY php.ini /usr/local/etc/php/conf.d/zz-linkvideo.ini
COPY entrypoint.sh /usr/local/bin/linkvideo-entrypoint
RUN chmod +x /usr/local/bin/linkvideo-entrypoint \
    && echo 'ServerName localhost' > /etc/apache2/conf-enabled/servername.conf

ENV COMPOSER_HOME=/tmp/composer
WORKDIR /var/www/html

ENTRYPOINT ["linkvideo-entrypoint"]
CMD ["apache2-foreground"]
