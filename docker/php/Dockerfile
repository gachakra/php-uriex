FROM php:8.5-cli

ARG TIMEZONE=Asia/Tokyo
ENV TZ=${TIMEZONE}

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip tzdata \
    && ln -snf /usr/share/zoneinfo/${TZ} /etc/localtime \
    && echo "${TZ}" > /etc/timezone \
    && printf 'date.timezone = %s\n' "${TZ}" > /usr/local/etc/php/conf.d/timezone.ini \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/php-uriex

RUN php -r 'if (!extension_loaded("uri")) { exit(1); }'
