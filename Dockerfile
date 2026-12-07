# Werkzeuge aus ihren offiziellen Images: feste Version, per Digest gesichert. Es gibt sie für amd64 und arm64,
# die Plattformen des Workflows (32-Bit-ARM unterstützt Home Assistant nicht mehr)
FROM gcr.io/go-containerregistry/crane:v0.22.1@sha256:1f968817b95790bed063f71175aa6b8ff879fa17064020415f3e18bb6e6a36e1 AS crane
FROM ghcr.io/jqlang/jq:1.8.2@sha256:b9c68867e5766576263a222e91db3de422d802069c7af70440e667a95344e486 AS jq

# PHP-Abhängigkeiten und Frontend-Assets in eigener Stufe: Composer, git und unzip bleiben aus dem fertigen Image draußen
FROM composer:2.11.3@sha256:5b2137f112f939a92788ceb5e55f54859d9dbf467a44037cf7760bdda949f365 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-dev --no-autoloader --prefer-dist
COPY . .
RUN composer dump-autoload --no-dev --optimize && php install.php

# Basis ohne Digest: jeder Build bekommt die aktuellen Sicherheitsupdates von Debian und PHP 8.5
FROM php:8.5-apache

# zip-Erweiterung (Upload, Download, Import). Feste Debian-Paketversionen würden den Build brechen, sobald der Mirror
# sie durch Sicherheitsupdates ersetzt – die Versionen kommen mit dem Basis-Image
# hadolint ignore=DL3008
RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev \
    && docker-php-ext-install zip \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite \
    # Produktions-Einstellungen: Fehler ins Log, nie in die Antwort (sonst stünden dort Meldungen mit Serverpfaden)
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY --from=crane /ko-app/crane /usr/local/bin/crane
COPY --from=jq /jq /usr/local/bin/jq
# DocumentRoot auf public/ und .htaccess für das Slim-Routing erlauben
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html
COPY --from=vendor /app ./
RUN mkdir -p data && chown -R www-data:www-data data

EXPOSE 80

COPY --chmod=755 entrypoint.sh /usr/local/bin/entrypoint.sh

# Version für den MCP-Server (serverInfo); docker-publish.yml setzt sie aus dem Release-Tag
ARG CONVERTER_VERSION=dev
ENV CONVERTER_VERSION=${CONVERTER_VERSION}
ENTRYPOINT ["entrypoint.sh"]
