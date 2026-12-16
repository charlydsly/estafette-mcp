# Estafette for VPS and cloud: Apache + PHP, the web root is public/.
# Configuration and data live in /data (mount a volume there).
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader
COPY src ./src
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative

FROM php:8.3-apache
# DOCX and ODT attachments need ZipArchive at runtime.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev \
    && docker-php-ext-install zip \
    && apt-get purge -y libzip-dev \
    && rm -rf /var/lib/apt/lists/* \
    && php -r 'exit(class_exists("ZipArchive") ? 0 : 1);'
RUN a2enmod rewrite headers \
    && sed -ri 's#/var/www/html#/var/www/estafette/public#g' /etc/apache2/sites-available/000-default.conf \
    && printf '<Directory /var/www/estafette/public>\n  AllowOverride All\n  Require all granted\n</Directory>\n' > /etc/apache2/conf-enabled/estafette.conf \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && echo 'expose_php = Off' > "$PHP_INI_DIR/conf.d/estafette.ini"
WORKDIR /var/www/estafette
COPY --from=vendor /app/vendor ./vendor
COPY bin ./bin
COPY public ./public
COPY src ./src
COPY resources ./resources
COPY config.example.php composer.json LICENSE ./
RUN chmod -R a+rX /var/www/estafette && mkdir -p /data/storage && chown -R www-data:www-data /data
ENV ESTAFETTE_CONFIG=/data/config.php \
    ESTAFETTE_STORAGE=/data/storage \
    ESTAFETTE_DOCKER=1
VOLUME ["/data"]
EXPOSE 80
