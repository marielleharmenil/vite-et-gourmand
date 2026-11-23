# =========================================================================
# Dockerfile — Vite & Gourmand (Symfony 6.4 + MySQL)
# -------------------------------------------------------------------------
# Conteneur proposé pour le dossier projet (conteneurisation documentée).
# L'application tourne en production sur Railway via Railpack (détection PHP) ;
# ce Dockerfile est une alternative locale/portable cohérente avec la stack
# réelle : PHP 8.2 + Apache + extension pdo_mysql.
#
# Constat au 23/11/2026 : aucun Dockerfile dans le dépôt ; compose.yaml est
# le template Symfony par défaut (Postgres), inadapté au projet (MySQL 8).
# Ce fichier est donc un ajout, sans modification des fichiers existants.
#
# Usage :
#   docker build -t vite-gourmand .
#   docker run -p 8080:80 -e DATABASE_URL="mysql://app:app@host.docker.internal:3306/vite_gourmand" vite-gourmand
# =========================================================================

# Image PHP 8.2 avec Apache : cohérente avec la version locale (php 8.2.33).
FROM php:8.2-apache

# Extension MySQL (pdo_mysql) : indispensable pour Doctrine + MySQL 8.
RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers

# Composer : gestionnaire de dépendances PHP utilisé par le projet.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Répertoire de travail de l'application.
WORKDIR /var/www/html

# Copie des fichiers de dépendances d'abord (cache de build si le reste change).
COPY composer.json composer.lock symfony.lock ./

# Installation des dépendances (sans scripts : le cache est géré par Apache).
RUN composer install --no-scripts --no-autoloader --prefer-dist --no-progress

# Copie du reste de l'application.
COPY . .

# Génération de l'autoloader et des assets (AssetMapper).
RUN composer dump-autoload --optimize \
    && php bin/console asset-map:compile --env=prod

# Le document root Symfony est public/ : on le mappe dans la config Apache.
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# Port HTTP standard du conteneur Apache.
EXPOSE 80

# Variables attendues au lancement (jamais de secret en dur ici) :
#   APP_ENV=prod
#   APP_SECRET=             (valeur propre, fournie au lancement)
#   DATABASE_URL=           (mysql://user:pass@host:3306/vite_gourmand)
# Commandes à exécuter avant le premier lancement (hors conteneur) :
#   php bin/console doctrine:migrations:migrate --env=prod
