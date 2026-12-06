FROM php:8.3-fpm

# pcntl: queue:work の --timeout と、停止シグナル受信時のグレースフルシャットダウンに必要
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    zip \
    curl \
    libzip-dev \
    && docker-php-ext-install pdo_mysql zip pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# セキュリティ設定（expose_php / display_errors など）
COPY docker/php/conf.d/zz-security.ini /usr/local/etc/php/conf.d/zz-security.ini

WORKDIR /var/www/html
