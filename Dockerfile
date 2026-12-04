FROM php:8.5-apache-bookworm
ENV APACHE_DOCUMENT_ROOT /var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf
RUN sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf
RUN apt-get update && apt-get install -y git curl unzip zlib1g-dev libicu-dev g++ libpng-dev libjpeg-dev libfreetype6 libfreetype6-dev libmagickwand-dev libzip-dev
RUN pecl install imagick

COPY --from=composer/composer:latest-bin /composer /usr/bin/composer

RUN a2enmod rewrite
COPY docker/apache-caldav.conf /etc/apache2/conf-available/caldav.conf
RUN a2enconf caldav
RUN docker-php-ext-configure intl \
    && docker-php-ext-configure gd --with-jpeg --with-freetype \
    && docker-php-ext-install mysqli intl pdo pdo_mysql gd zip \
    && docker-php-ext-enable imagick

RUN echo "memory_limit = 512M" > "$PHP_INI_DIR/conf.d/app.ini"

RUN mkdir -p /var/www/html/public/media/cache \
    && chown -R www-data:www-data /var/www/html/public/media/cache

COPY docker-entrypoint.dev.sh /usr/local/bin/docker-entrypoint.dev.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.dev.sh

ENTRYPOINT ["docker-entrypoint.dev.sh"]
CMD ["apache2-foreground"]

