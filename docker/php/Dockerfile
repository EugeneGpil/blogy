FROM php:8.6-fpm

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libfreetype-dev libjpeg-dev libpng-dev libwebp-dev libonig-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" gd mbstring pdo_mysql \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2.11 /usr/bin/composer /usr/local/bin/composer
COPY php.ini /usr/local/etc/php/conf.d/zz-blogy.ini

ENV COMPOSER_HOME=/tmp/composer

WORKDIR /var/www/html
