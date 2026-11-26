# Imagen local que imita el hosting: PHP 8.3 + Apache leyendo .htaccess.
# En Hostinger se selecciona la misma versión de PHP desde hPanel.
FROM php:8.3-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip \
 && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-install pdo_mysql \
 && a2enmod rewrite headers \
 && cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# La raíz web es public/: .env, src/ y vendor/ quedan fuera del alcance del navegador.
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf
