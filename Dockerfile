FROM php:8.3-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
        libicu-dev libjpeg62-turbo-dev libpng-dev libxml2-dev libzip-dev \
        git nodejs npm unzip \
    && docker-php-ext-configure gd --with-jpeg \
    && docker-php-ext-install bcmath gd intl mbstring opcache pdo_pgsql zip \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY composer.json composer.lock package.json package-lock.json ./
RUN composer install --no-dev --no-interaction --no-progress --optimize-autoloader \
    && npm ci --ignore-scripts
COPY . .
RUN npm run build \
    && sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf /etc/apache2/apache2.conf \
    && chown -R www-data:www-data storage bootstrap/cache

COPY docker/entrypoint.sh /usr/local/bin/citypulse-entrypoint
COPY docker/php.ini /usr/local/etc/php/conf.d/citypulse-upload.ini
RUN chmod +x /usr/local/bin/citypulse-entrypoint

ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr PORT=8080
EXPOSE 8080
ENTRYPOINT ["citypulse-entrypoint"]
