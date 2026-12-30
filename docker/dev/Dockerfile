FROM php:8.3-cli-alpine
WORKDIR /app
ENV COMPOSER_HOME=/tmp/composer
COPY --from=composer/composer:2-bin /composer /usr/local/bin/composer
RUN --mount=type=secret,id=proxy_ca,target=/etc/ssl/cert.pem apk add --no-cache git unzip icu-libs libzip oniguruma libpng \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev oniguruma-dev libpng-dev \
    && docker-php-ext-install -j2 pdo_mysql intl mbstring calendar zip gd \
    && apk del .build-deps
RUN --mount=type=secret,id=proxy_ca,target=/etc/ssl/cert.pem apk add --no-cache imagemagick imagemagick-heic imagemagick-jpeg imagemagick-webp
COPY docker/dev/imagemagick-policy.xml /etc/ImageMagick-7/policy.xml
