FROM php:8.3-apache-bookworm

WORKDIR /var/www/html

# Install system dependencies and PHP extensions required by Laravel 12 + Google API
RUN apt-get update && apt-get install -y \
    git \
    unzip \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    libicu-dev \
    libpq-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        pdo_pgsql \
        mbstring \
        exif \
        pcntl \
        bcmath \
        gd \
        zip \
        intl \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Point Apache DocumentRoot to Laravel's public/ directory
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# Allow large mobile video uploads and long streaming requests
RUN printf "upload_max_filesize=2G\npost_max_size=2G\nmax_execution_time=300\nmemory_limit=512M\n" \
    > /usr/local/etc/php/conf.d/watchparty.ini

# Copy application source
COPY . .

# Install production PHP dependencies
ENV COMPOSER_PROCESS_TIMEOUT=900
RUN composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist

# Prepare writable storage directories and startup script
RUN mkdir -p storage/app/google storage/app/private_media bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x docker/start.sh

EXPOSE 80

CMD ["docker/start.sh"]
