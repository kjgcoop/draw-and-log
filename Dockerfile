FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
# The extensions are checked in the final image, not in this one.
RUN composer install --no-dev --no-interaction --no-autoloader --ignore-platform-reqs
COPY src ./src
RUN composer dump-autoload --no-dev --optimize

FROM php:8.4-apache
# curl, fileinfo, mbstring and pdo_sqlite already come with this image.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libjpeg-dev libpng-dev libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" exif gd \
    && rm -rf /var/lib/apt/lists/*

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/draw-and-log.ini
COPY docker/entrypoint.sh /usr/local/bin/draw-and-log-entrypoint

WORKDIR /app
COPY . .
COPY --from=vendor /app/vendor ./vendor
RUN mkdir -p data logs && chmod +x /usr/local/bin/draw-and-log-entrypoint \
    # Fail now, rather than on the first upload, if anything is missing.
    && php -r 'exit(array_diff(["curl", "exif", "fileinfo", "gd", "mbstring", "pdo_sqlite"], get_loaded_extensions()) ? 1 : 0);' \
    && php -r 'exit(imagetypes() & IMG_JPG && imagetypes() & IMG_PNG && imagetypes() & IMG_WEBP ? 0 : 1);'

ENTRYPOINT ["draw-and-log-entrypoint"]
CMD ["apache2-foreground"]
