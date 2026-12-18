FROM php:8.2-fpm-alpine

RUN apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
        libxml2-dev oniguruma-dev curl-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql dom mbstring curl opcache \
    && apk del .build-deps

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

# Cache dependency resolution separately from application code.
COPY composer.* ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts

COPY . .
RUN composer dump-autoload --optimize --no-dev

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-optimai.ini

EXPOSE 9000
CMD ["php-fpm"]
