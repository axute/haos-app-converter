# crane aus dem offiziellen Image: feste Version, per Digest gesichert (gibt es für amd64 und arm64,
# die Plattformen des Workflows; 32-Bit-ARM unterstützt Home Assistant nicht mehr)
FROM gcr.io/go-containerregistry/crane:v0.22.1@sha256:1f968817b95790bed063f71175aa6b8ff879fa17064020415f3e18bb6e6a36e1 AS crane

FROM php:8.3-apache

# Apache mod_rewrite aktivieren für Slim Framework
RUN a2enmod rewrite

# Benötigte System-Abhängigkeiten installieren
RUN apt-get update && apt-get install -y \
    unzip \
    libzip-dev \
    git \
    jq \
    && docker-php-ext-install zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=crane /ko-app/crane /usr/local/bin/crane
# Arbeitsverzeichnis setzen
WORKDIR /var/www/html

# Composer kopieren (Multi-stage build approach)
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Projektdateien kopieren
COPY . .

# Abhängigkeiten installieren
RUN composer install --no-interaction --no-dev --optimize-autoloader && php install.php

# Berechtigungen für das Datenverzeichnis setzen
RUN mkdir -p data && chown -R www-data:www-data data

# Apache DocumentRoot auf /public setzen und AllowOverride aktivieren
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf
RUN sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# AllowOverride All setzen, damit .htaccess funktioniert
RUN echo "<Directory /var/www/html/public>\n\
    Options Indexes FollowSymLinks\n\
    AllowOverride All\n\
    Require all granted\n\
</Directory>" >> /etc/apache2/apache2.conf

# Port 80 freigeben
EXPOSE 80

# Entrypoint Script hinzufügen und ausführbar machen
COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

ENTRYPOINT ["entrypoint.sh"]
