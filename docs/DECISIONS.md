# Journal des décisions

Chaque entrée est datée (AAAA-MM-JJ) et justifiée. Les réponses aux « Questions à trancher » du sujet figureront ici.

## 2026-11-30 — Base de données : MySQL 8.4 LTS dans Docker

- **Décision** : remplacer le PostgreSQL 16 de la recette Doctrine par l'image `mysql:8.4`.
- **Pourquoi** : le sujet impose MySQL 8 ; la 8.4 est la version LTS de la branche 8 (support long).
  `DATABASE_URL` déclare `serverVersion=8.4.0` et `charset=utf8mb4` (accents, caractères spéciaux des titres).

## 2026-11-30 — Utilisateur MySQL applicatif avec droits sur `app%`

- **Décision** : l'application se connecte avec l'utilisateur `app` (jamais root). Un script d'initialisation
  (`docker/mysql/init/01-grants.sql`) lui accorde tous les droits sur les bases dont le nom commence par `app`.
- **Pourquoi** : l'image ne donne à `app` que des droits sur `app` ; il faut aussi pouvoir créer `app_test`,
  la base dédiée aux tests PHPUnit (suffixe `_test` ajouté par Doctrine en environnement de test).
- **À savoir** : le script ne s'exécute qu'au premier démarrage (volume vide). En cas de changement :
  `docker compose down -v` puis `docker compose up -d`.

## 2026-11-30 — Port MySQL fixe sur l'hôte

- **Décision** : `compose.override.yaml` publie MySQL sur `127.0.0.1:3306` (modifiable via `MYSQL_HOST_PORT`)
  au lieu d'un port aléatoire.
- **Pourquoi** : on lance `php bin/console` directement ; un port aléatoire n'est utilisable qu'à travers le Symfony CLI.

## 2026-11-30 — Secrets et fichiers `.env`

- **Décision** : `.env` (versionné) ne contient que des valeurs factices de développement ; les vraies valeurs vont
  dans `.env.local` (ignoré par Git). `.env.example` liste toutes les variables nécessaires, sans secret.
- **À noter** : `.env.dev` contient un `APP_SECRET` versionné par la recette Symfony. C'est le comportement normal de
  la recette : il ne sert qu'en développement et n'est jamais utilisé en production. On le laisse tel quel.
