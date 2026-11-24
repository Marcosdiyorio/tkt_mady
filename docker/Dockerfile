FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libzip-dev \
        libcurl4-openssl-dev \
        libonig-dev \
        unzip \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql zip curl mbstring \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

COPY php.ini /usr/local/etc/php/conf.d/99-tkt.ini
COPY apache.conf /etc/apache2/conf-available/tkt.conf
COPY entrypoint.sh /usr/local/bin/tkt-entrypoint

RUN a2enconf tkt \
    && chmod +x /usr/local/bin/tkt-entrypoint

WORKDIR /var/www/html

ENTRYPOINT ["tkt-entrypoint"]
CMD ["apache2-foreground"]
