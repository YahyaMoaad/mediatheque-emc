# Médiathèques d'Agadir — gestion d'un réseau de médiathèques

Projet du challenge PFE Education Media Company, **sujet 4** : un outil pour un réseau de deux médiathèques
(Talborjt et Dakhla, Agadir) qui gère le catalogue (œuvres, éditions, exemplaires), les adhérents et leurs formules,
les prêts, réservations, pénalités et transferts entre sites.

Stack : Symfony 7.4, PHP 8.2+, MySQL 8.4, Doctrine ORM et migrations, Twig + Stimulus/Turbo (AssetMapper),
EasyAdmin 5, PHPUnit.

## Niveaux

| Niveau | État |
|---|---|
| 1. Modéliser | ✅ Modèle, migration, données de démonstration, back-office |
| 2. Règles métier | ⏳ À faire |
| 3. Produit (rôles, catalogue public, espace adhérent, statistiques) | ⏳ Connexion et rôles en place ; le reste est à faire |
| 4. API Open Library | ⏳ À faire |
| 5. Docker complet + `INSTALL.md` | ⏳ À faire (seul MySQL tourne dans Docker pour l'instant) |

## Ce qui fonctionne

- **Modèle de données** : 18 entités. Le diagramme et les choix sont dans [`docs/MODELE.md`](docs/MODELE.md), les
  décisions datées dans [`docs/DECISIONS.md`](docs/DECISIONS.md).
- **Données de démonstration** cohérentes et reproductibles, avec Faker en `fr_FR` et une graine fixe :
  - 2 sites et 3 formules (Standard, Jeune, Famille) ;
  - environ 60 œuvres réelles, complétées par des œuvres fictives, soit 300 éditions et environ 600 exemplaires ;
  - 150 adhérents fictifs ;
  - des prêts passés et en cours (dont des retards), des files de réservation, des exemplaires mis de côté, un
    transfert en cours, un exemplaire perdu, un exemplaire abîmé et des pénalités.
- **Connexion** par formulaire (`/login`) ; les comptes désactivés sont refusés.
- **Back-office** EasyAdmin (`/admin`), réservé aux bibliothécaires :
  - tableau de bord avec les compteurs clés ;
  - gestion de tous les objets, avec libellés en français, recherche et filtres ;
  - formules et utilisateurs réservés aux administrateurs.
- **Tests** : cohérence des données de démonstration, connexion, droits d'accès au back-office (34 tests).

## Ce qui reste à faire

- **Niveau 2** : services métier pour le prêt, le retour, la prolongation, la réservation FIFO, les pénalités et
  les transferts, avec transactions et verrous. Au niveau 1, prêts et réservations se saisissent dans le
  back-office **sans contrôle des règles**.
- **Niveau 3** : catalogue public avec recherche, espace adhérent, statistiques.
- **Niveau 4** : import de fiches depuis Open Library par ISBN, à l'unité et par lot.
- **Niveau 5** : `docker compose up` complet et `INSTALL.md`.

## Lancer le projet (développement, Windows / PowerShell)

Prérequis : PHP 8.2+ (avec `intl` et `pdo_mysql`), Composer, Docker, Symfony CLI.

```powershell
composer install
docker compose up -d                                   # MySQL 8.4 sur le port 3306
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:fixtures:load -n              # environ 20 s
symfony serve -d                                       # http://127.0.0.1:8000
```

Les variables nécessaires sont listées dans [`.env.example`](.env.example). Mettez vos valeurs dans `.env.local`.

### Tests

```powershell
php bin/console doctrine:database:create --env=test --if-not-exists
php bin/console doctrine:migrations:migrate -n --env=test
php bin/phpunit
```

## Comptes de démonstration

Le mot de passe est **`demo1234`** pour les trois comptes.

| Email | Rôle | Accès |
|---|---|---|
| `admin@mediatheque.test` | Administrateur | Tout le back-office, y compris formules et utilisateurs |
| `biblio@mediatheque.test` | Bibliothécaire (site Talborjt) | Back-office, sauf formules et utilisateurs |
| `adherent@mediatheque.test` | Adhérent (Salma Bennani) | 2 prêts en cours (dont 1 en retard) et 1 réservation ; l'espace adhérent arrive au niveau 3 |

Toutes les personnes des données de démonstration sont fictives. Leurs emails utilisent le domaine réservé
`example.com`.
