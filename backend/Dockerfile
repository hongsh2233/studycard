# 교회(ncpcog) backend/Dockerfile과 같은 사양 — PHP 8.4.27(PHP2Shell 패치) + PostgreSQL + Redis + opcache.
# + intl: 한국 음력 공휴일(설날·추석·부처님오신날)을 ICU 단기(dangi) 달력으로 계산(상황별 노출).
FROM php:8.4.27-fpm

RUN apt-get update && apt-get install -y \
    git unzip libpq-dev libzip-dev libonig-dev libcurl4-openssl-dev libicu-dev \
    libwebp-dev libjpeg62-turbo-dev libpng-dev $PHPIZE_DEPS \
    && docker-php-ext-configure gd --with-webp --with-jpeg \
    && docker-php-ext-install pdo pdo_pgsql zip mbstring curl bcmath gd opcache intl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*

# 그림·음성 업로드(각 4MB) + CSV 가져오기(10MB) 여유
RUN { echo 'upload_max_filesize=25M'; echo 'post_max_size=60M'; echo 'max_file_uploads=40'; } > /usr/local/etc/php/conf.d/uploads.ini
RUN { echo 'memory_limit=512M'; echo 'max_execution_time=120'; } > /usr/local/etc/php/conf.d/limits.ini

ENV PHP_OPCACHE_VALIDATE_TIMESTAMPS=0
RUN { \
    echo 'opcache.enable=1'; \
    echo 'opcache.enable_cli=1'; \
    echo 'opcache.memory_consumption=128'; \
    echo 'opcache.interned_strings_buffer=16'; \
    echo 'opcache.max_accelerated_files=20000'; \
    echo 'opcache.validate_timestamps=${PHP_OPCACHE_VALIDATE_TIMESTAMPS}'; \
    echo 'expose_php=Off'; \
    } > /usr/local/etc/php/conf.d/zz-opcache.ini

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY . .

RUN mkdir -p bootstrap/cache storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app/public \
    && chmod -R 775 bootstrap/cache storage

ENV COMPOSER_MEMORY_LIMIT=-1
RUN composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader

# 업로드 파일(그림·음성) 공개 경로 /storage → storage/app/public
RUN php artisan storage:link || true

ENV PHP_CLI_SERVER_WORKERS=4

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh
ENTRYPOINT ["docker-entrypoint.sh"]

EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000", "--no-reload"]
