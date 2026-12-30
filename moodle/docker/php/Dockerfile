FROM php:8.4-apache-bookworm

# Oldest PHP release that may be built. 8.3.36 fixes CVE-2026-109618 and
# CVE-2026-109619; 8.3.38 fixes Apache module memory corruption
# (CVE-2026-150630, CVE-2026-151113). A stale cached base image stops here:
# rebuild with `docker compose build --pull web`. Raise this with each PHP
# security release.
ENV PHP_MINIMUM_VERSION=8.3.38
RUN php -r '$min = getenv("PHP_MINIMUM_VERSION"); if (version_compare(PHP_VERSION, $min, "<")) { fwrite(STDERR, "PHP " . PHP_VERSION . " is older than $min. Run: docker compose build --pull web\n"); exit(1); }'

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        cron \
        git \
        libcurl4-openssl-dev \
        libfreetype6-dev \
        libicu-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libpq-dev \
        libwebp-dev \
        libxml2-dev \
        libzip-dev \
        unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        curl \
        exif \
        gd \
        intl \
        opcache \
        pcntl \
        pdo_pgsql \
        pgsql \
        soap \
        zip \
    && a2enmod rewrite \
    && sed -ri -e 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
    && { \
        echo '<Directory /var/www/html/public>'; \
        echo '    AllowOverride All'; \
        echo '    Require all granted'; \
        echo '</Directory>'; \
      } > /etc/apache2/conf-available/moodle-public.conf \
    && a2enconf moodle-public \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY php.ini /usr/local/etc/php/conf.d/moodle-dev.ini

RUN mkdir -p /var/moodledata \
    && chown -R www-data:www-data /var/moodledata /var/www/html

WORKDIR /var/www/html
