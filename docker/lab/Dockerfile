# SEO-OPS lab image: PHP 8.3 FPM + pdo_pgsql. Build context = the workspace root
# (parent of omnichannel-client and omnichannel-addons), see docker-compose.yml.
FROM php:8.3-fpm-bookworm AS php-base

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libpq-dev libzip-dev libicu-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libwebp-dev \
        libonig-dev libxml2-dev unzip git postgresql-client curl \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql intl zip gd bcmath pcntl exif opcache mbstring \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY omnichannel-client/docker/lab/php/lab.ini /usr/local/etc/php/conf.d/zz-lab.ini

# Folder name matches LabMode's lab_folder_patterns (seo-ops-lab*): one of three lab signals.
WORKDIR /srv/seo-ops-lab

# ---- dev/test: code is bind-mounted, vendor lives in a named volume ----
FROM php-base AS dev
ENV COMPOSER_ALLOW_SUPERUSER=1
CMD ["php-fpm"]

# ---- prod-oriented: code baked into the image, no dev dependencies ----
FROM php-base AS prod
COPY omnichannel-addons /srv/omnichannel-addons
COPY omnichannel-client /srv/seo-ops-lab
RUN rm -rf /srv/seo-ops-lab/addons /srv/seo-ops-lab/vendor /srv/seo-ops-lab/.env \
    && ln -s /srv/omnichannel-addons /srv/seo-ops-lab/addons \
    && composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
CMD ["php-fpm"]
