FROM php:8.2-apache

# Install system dependencies and PHP extensions needed by the app (cURL for Cloudflare D1, GD/mbstring for TCPDF)
RUN apt-get update && apt-get install -y --no-install-recommends \
    libcurl4-openssl-dev \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libonig-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) curl gd mbstring pdo \
    && a2enmod rewrite headers \
    && sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
    && rm -rf /var/lib/apt/lists/*

# Production PHP configuration
RUN { \
    echo "display_errors = Off"; \
    echo "log_errors = On"; \
    echo "error_log = /dev/stderr"; \
    echo "upload_max_filesize = 10M"; \
    echo "post_max_size = 12M"; \
    echo "session.cookie_httponly = 1"; \
    echo "session.use_strict_mode = 1"; \
    } > /usr/local/etc/php/conf.d/production.ini

WORKDIR /var/www/html

COPY . /var/www/html/

# Remove any local backup or secret files if accidentally present in build context
RUN rm -f /var/www/html/.env /var/www/html/.env.* \
    && find /var/www/html -name "*.original" -delete \
    && sed -i 's/\r$//' /var/www/html/docker-entrypoint.sh \
    && chown -R www-data:www-data /var/www/html/images \
    && chmod +x /var/www/html/docker-entrypoint.sh

EXPOSE 8080

ENTRYPOINT ["/var/www/html/docker-entrypoint.sh"]
