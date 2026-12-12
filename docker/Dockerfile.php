FROM php:8.4-cli-alpine

RUN apk add --no-cache \
        sqlite-dev \
        rrdtool \
        git \
        unzip \
    && docker-php-ext-install -j"$(nproc)" pdo pdo_sqlite pdo_mysql \
    && rm -rf /var/cache/apk/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /workspace
