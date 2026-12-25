FROM php:8.2-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libonig-dev \
    && docker-php-ext-install pdo_mysql mbstring \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Serve only public/ and disable .htaccess ("Require local") inside the container network
RUN printf '%s\n' \
    '<VirtualHost *:80>' \
    '    DocumentRoot /var/www/html/public' \
    '    DirectoryIndex index.php' \
    '    <Directory /var/www/html/public>' \
    '        AllowOverride None' \
    '        Require all granted' \
    '    </Directory>' \
    '    ErrorLog ${APACHE_LOG_DIR}/error.log' \
    '    CustomLog ${APACHE_LOG_DIR}/access.log combined' \
    '</VirtualHost>' \
    > /etc/apache2/sites-available/000-default.conf

# Basic production-safe PHP defaults
RUN printf '%s\n' \
    'display_errors=Off' \
    'log_errors=On' \
    'date.timezone=Africa/Tripoli' \
    > /usr/local/etc/php/conf.d/ilmia.ini

WORKDIR /var/www/html

COPY app/ ./app/
COPY bin/ ./bin/
COPY database/ ./database/
COPY public/ ./public/
COPY views/ ./views/

# Ensure no local credentials file ever sneaks into the image
RUN rm -f /var/www/html/app/database.local.php \
    && chown -R www-data:www-data /var/www/html

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1/") !== false ? 0 : 1);'
