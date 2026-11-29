# Vite & Gourmand

Projet réalisé dans le cadre de l'ECF du Graduate Développeur Web et Web Mobile de STUDI.

Vite & Gourmand est une application web destinée à une entreprise de traiteur bordelaise. Elle permet aux visiteurs de consulter les menus, aux clients de créer un compte et de passer une commande, aux employés de gérer les commandes et à l'administrateur de consulter des statistiques (lecture NoSQL).

## Technologies utilisées

- PHP 8.2 · Symfony 6.4 LTS · MySQL 8
- Doctrine ORM · Twig · HTML5 / CSS / JavaScript (fetch asynchrone)
- MongoDB (statistiques administrateur) · Docker · Git / GitHub · Railway

## Fonctionnalités principales

- Consultation des menus et filtres dynamiques ;
- Compte client, connexion, historique et annulation d'une commande en attente ;
- Commande avec règles métier (délai 48 h, nombre minimum de personnes, remise, livraison) ;
- Espace employé : liste, filtres et changement de statut des commandes ;
- Espace administrateur : statistiques par menu chargées en `fetch()` depuis une base MongoDB ;
- Pages Contact, Mentions légales et CGV.

Fonctionnalités prévues au cahier des charges mais partielles ou non implémentées : avis clients et leur modération, certaines fonctions d'administration, envoi réel des emails (SMTP), déploiement du repli MySQL des statistiques (voir « Limites »).

## Environnements

- **Local de démonstration testé (29/11/2026)** : procédure décrite ci-dessous. C'est la configuration qui a produit les captures et le scénario des 185 €.
- **Version déployée sur Railway** : une autre instance existe (voir « Déploiement Railway »). Elle ne contient pas nécessairement les dernières fonctionnalités de cette branche.

## Prérequis

- PHP 8.2 (extensions `pdo_mysql`, et `mongodb` pour le pilote MongoDB) ;
- Composer ;
- Docker Desktop (pour MySQL et MongoDB) ;
- Git.

## 1. Lancer les services de données

Deux façons (les ports attendus sont `3307` pour MySQL et `27017` pour MongoDB) :

- **Voie du dépôt (documentée)** : `docker compose -f compose.studi.yaml up -d` — fournit MySQL (port 3307), MongoDB (27017) et l'application conteneurisée (port 8080).
- **Voie testée le 29/11 (conteneurs locaux du poste de démonstration)** : `docker start mysql-vg-studi mongo-vg` (MySQL sur 3307, MongoDB sur 27017).

> Nota de cohérence : les scripts `database/*.sql`, `compose.studi.yaml`, le `Dockerfile` et le service MongoDB ciblent par défaut la base nommée `vite_gourmand`. L'environnement **testé le 29/11** utilise la base **`vite_et_gourmand`** dans MySQL. Pour reproduire à l'identique l'environnement de démonstration, vous devez créer la base **`vite_et_gourmand`** (cf. section « Base de données »).

## 2. Configuration locale — `.env.local` (placeholders uniquement)

Créer un fichier `.env.local` (jamais versionné, toujours ignoré) et y renseigner :

```env
DATABASE_URL="mysql://app:VOTRE_MOT_DE_PASSE@127.0.0.1:3307/vite_et_gourmand?serverVersion=8.0.36&charset=utf8mb4"
MONGODB_URI=mongodb://127.0.0.1:27017
```

- `DATABASE_URL` : connexion MySQL **testée** → port **3307**, base **`vite_et_gourmand`**.
- `MONGODB_URI` : connexion MongoDB locale (les statistiques ne sont actives que si cette variable est définie).

## 3. Base de données (MySQL)

### Compte applicatif dédié et privilèges

Le compte utilisé par l'application en local est un compte **dédié** `app`, avec des privilèges **restreints à la base applicative** :

```sql
CREATE USER IF NOT EXISTS 'app'@'%' IDENTIFIED BY 'MOT_DE_PASSE';
GRANT SELECT, INSERT, UPDATE, DELETE ON vite_et_gourmand.* TO 'app'@'%';
FLUSH PRIVILEGES;
```

> Les opérations de mise en place (création de base, migrations, imports) nécessitent un compte disposant des privilèges de structure (`CREATE`/`ALTER`), à n'utiliser que pour l'installation, pas pour le fonctionnement courant.

### Initialiser la base

1. Créer la base **`vite_et_gourmand`** (si l'environnement de démonstration doit être reproduit à l'identique) ;
2. Importer le schéma et les données :
   ```bash
   mysql -u<root_local> -p < database/schema.sql
   mysql -u<root_local> -p < database/data.sql
   ```
   (éditer le `CREATE DATABASE`/`USE` en tête des scripts si vous choisissez un autre nom de base) ;

   ou, si le compte dispose des droits DDL :
   ```bash
   php bin/console doctrine:database:create
   php bin/console doctrine:migrations:migrate
   php bin/console doctrine:fixtures:load   # remplace les données existantes
   ```

## 4. Installation de l'application

```bash
composer install
php bin/console importmap:install
```

## 5. Lancer le serveur local

```bash
symfony server:start
# ou
php -S 127.0.0.1:8000 -t public
```

Application accessible sur : `http://127.0.0.1:8000/`. Le terminal du serveur doit rester ouvert.

## 6. Comptes de démonstration

- **Client** : `berk@mail.com` (roles `ROLE_USER`) ;
- **Employé** : `employe@vite-gourmand.fr` (`ROLE_EMPLOYEE`) ;
- **Administrateur** : `admin@vite-gourmand.fr` (`ROLE_ADMIN`).

Les mots de passe ne sont pas versionnés dans le dépôt : ils figurent dans le manuel de démonstration fourni avec les livrables (document séparé, non publié ici).

## 7. Statistiques administrateur via `fetch()`

- Page **`/admin`** (protégée `ROLE_ADMIN`) : affiche les statistiques chargées en asynchrone via `fetch()` vers **`/admin/stats`** (route sécurisée, JSON).
- **Source MongoDB** : collections `statistiques_menus` et `commandes_decomptees` de la base MongoDB ciblée par l'application ; un filtre optionnel `?mois=AAAA-MM` limite la période.
- **Peuplement automatique** : lorsqu'une commande passe au statut **« livrée »** ou **« terminée »** (espace employé), l'application écrit (upsert) dans MongoDB, en fonction du mois de **création** de la commande.
- **Anti double comptage** : la collection `commandes_decomptees` mémorise chaque commande déjà comptée ; un changement de statut ultérieur ne modifie pas les statistiques.

> **Scénario de démonstration testé le 29/11/2026** : une commande « Menu Élégance », 6 personnes, **185 €** (180 € + 5 € livraison), passée au statut « livrée » puis « terminée ». `/admin` affiche **« 1 commande – 185 € »**, source **mongodb**, avec ou sans le filtre `2026-11`. L'absence de double comptage a été vérifiée (livrée → terminée ne modifie pas les stats).

### Limites des statistiques (assumées)

- Le **repli MySQL** ne s'active que si `MONGODB_URI` n'est **pas définie** au chargement. Il n'est **pas** déclenché par le seul arrêt du conteneur MongoDB (l'URI restant définie, le service reste actif et la requête renvoie une liste vide au lieu de basculer). **Non validé en conditions réelles** à la date de ce README.

## 8. Limites générales connues

- Avis clients + modération : absents ;
- Emails : non réellement envoyés (`MAILER_DSN=null://null`) ;
- Gestion CRUD des comptes employés : absente ;
- Le montant et les captures de démonstration reflètent l'environnement local testé, pas la production.

## 9. Structure principale

- `src/Controller/` · `src/Entity/` · `src/Service/` (dont `StatsMongoService`) ;
- `templates/` · `public/` · `migrations/` · `database/` (scripts SQL d'installation) · `config/`.

## 10. Gestion de code (Git)

- `main` : production ; `develop` : développement ; `feature/*` : fonctionnalités ; `release/*` : branches de livraison.
- La branche livrée pour l'évaluation : `release/studi-dwwm-2027`.
- Dépôt : `https://github.com/marielleharmenil/vite-et-gourmand`

## 11. Déploiement Railway (existant) — distinct du local testé

- La production utilisée pendant la formation : `https://vite-et-gourmand-production-c909.up.railway.app/`.
- Elle repose sur Railpack (détection PHP), une base **MySQL sur Railway**, `DATABASE_URL`, `APP_ENV=prod`, `APP_SECRET` et les migrations Doctrine.
- La branche de livraison `release/studi-dwwm-2027` n'est **pas** déployée sur Railway à la date de ce README.
- Si un déploiement était souhaité, il faudrait notamment fournir côté Railway une variable `MONGODB_URI` (base MongoDB : MongoDB Atlas conseillé, ou un conteneur MongoDB hébergé) et exécuter les commandes de démarrage nécessaires. Cette procédure n'est pas décrite ici car **non testée** à ce jour.

## Remarque

Le projet a été développé dans le cadre d'une évaluation : certaines fonctionnalités du cahier des charges ne sont pas finalisées. Les fonctionnalités indiquées comme disponibles ont été testées en local au cours du développement. Aucun secret de configuration n'est présent dans ce dépôt.