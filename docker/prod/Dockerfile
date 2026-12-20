# Imagem de PRODUÇÃO do linkVideo (Coolify).
# O ambiente local de desenvolvimento usa outra imagem: docker/php e compose.yaml.
# Passo a passo do deploy em docs/deploy-coolify.md.

# ---------------------------------------------------------------------------
# 1) Assets (Vite + Tailwind), servidos na raiz do domínio: /build/...
# ---------------------------------------------------------------------------
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
# O projeto inteiro (menos o que o .dockerignore tira): o Tailwind procura classes em todo
# o código, não só nas telas. Ex.: cores dos enums (classificação indicativa) e das
# etiquetas de Atividades (app/Models/ActivityLog.php). Igual ao build local.
COPY . .
RUN npx vite build

# ---------------------------------------------------------------------------
# 2) Dependências PHP, sem as de desenvolvimento
# ---------------------------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-scripts

# ---------------------------------------------------------------------------
# 3) Aplicação: PHP 8.2 + Apache (a mesma versão do ambiente local e dos testes)
# ---------------------------------------------------------------------------
FROM php:8.2-apache

# gd + exif: versão leve da capa (App\Support\CoverImage), inclusive fotos de celular giradas.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql zip gd exif bcmath opcache \
    && a2enmod rewrite headers

COPY docker/prod/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/prod/php.ini /usr/local/etc/php/conf.d/zz-linkvideo.ini
COPY docker/prod/entrypoint.sh /usr/local/bin/linkvideo-entrypoint
RUN sed -i 's/\r$//' /usr/local/bin/linkvideo-entrypoint \
    && chmod +x /usr/local/bin/linkvideo-entrypoint \
    && printf 'ServerName localhost\nServerTokens Prod\nServerSignature Off\n' > /etc/apache2/conf-enabled/zz-linkvideo.conf

WORKDIR /var/www/html
COPY --from=vendor --chown=www-data:www-data /app /var/www/html
COPY --from=assets --chown=www-data:www-data /app/public/build /var/www/html/public/build

# A lista de pacotes do Laravel (package:discover) é gerada pelo entrypoint, ao subir o container.

ENTRYPOINT ["linkvideo-entrypoint"]
CMD ["apache2-foreground"]
