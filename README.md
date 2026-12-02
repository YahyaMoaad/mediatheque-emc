# Médiathèques d'Agadir — gestion d'un réseau de médiathèques

Projet du challenge PFE Education Media Company, **sujet 4** : un outil pour un réseau de deux médiathèques
(Talborjt et Dakhla, Agadir) qui gère le catalogue (œuvres, éditions, exemplaires), les adhérents et leurs formules,
les prêts, réservations, pénalités et transferts entre sites.

Stack : Symfony 7.4, PHP 8.4 (8.2+ dans `composer.json`, mais les dépendances verrouillées exigent 8.4), MySQL 8.4, Doctrine ORM et migrations, Twig + Stimulus/Turbo et Bootstrap 5
(AssetMapper, sans Node), EasyAdmin 5, PHPUnit.

## Niveaux

| Niveau | État |
|---|---|
| 1. Modéliser | ✅ Modèle, migration, données de démonstration, back-office |
| 2. Règles métier | ✅ Services transactionnels avec verrous, tests, back-office branché sur les services |
| 3. Produit (rôles, catalogue public, espace adhérent, statistiques) | ✅ Catalogue public, espace adhérent, statistiques |
| 4. API Open Library | ✅ Import par ISBN à l'unité (vérifié avant enregistrement) et par lot (back-office et commande) |
| 5. Docker complet + `INSTALL.md` | ✅ `docker compose up -d --build` : application, serveur web et MySQL, données de démonstration automatiques |

## Ce qui fonctionne

- **Modèle de données** : 18 entités. Le diagramme et les choix sont dans [`docs/MODELE.md`](docs/MODELE.md), les
  décisions datées dans [`docs/DECISIONS.md`](docs/DECISIONS.md).
- **Données de démonstration** cohérentes et reproductibles, avec Faker en `fr_FR` et une graine fixe :
  - 2 sites et 3 formules (Standard, Jeune, Famille) ;
  - environ 60 œuvres réelles, complétées par des œuvres fictives, soit 300 éditions et environ 600 exemplaires ;
  - 150 adhérents fictifs ;
  - 15 éditions récemment acquises et jamais empruntées ;
  - des prêts passés et en cours (dont des retards), des files de réservation, des exemplaires mis de côté, un
    transfert en cours, un exemplaire perdu, un exemplaire abîmé et des pénalités.
- **Connexion** par formulaire (`/login`) ; les comptes désactivés sont refusés.
- **Back-office** EasyAdmin (`/admin`), réservé aux bibliothécaires :
  - tableau de bord avec les compteurs clés ;
  - gestion de tous les objets, avec libellés en français, recherche et filtres ;
  - formules et utilisateurs réservés aux administrateurs.
- **Règles métier** (niveau 2), dans des services transactionnels avec verrous pessimistes (`src/Service`) :
  - prêt : abonnement actif, quota de la formule, blocage à partir de 50 MAD d'impayés, exemplaire disponible
    sur le site ou mis de côté pour l'adhérent ;
  - retour : pénalité de retard (tarif journalier plafonné), puis attribution au premier réservant (FIFO), sur
    place ou par transfert vers son site de retrait ;
  - prolongation : pas de retard, nombre maximal de prolongations, personne en attente sur l'édition ;
  - réservation : quota, pas de doublon, pas sur une édition déjà empruntée ni disponible en rayon ; un exemplaire
    de l'autre site est transféré ;
  - mises de côté de 7 jours, expirées par `php bin/console app:reservations:expire` (à lancer chaque jour) ;
  - transferts (expédition, réception), pertes (prix de remplacement facturé) et dégradations.
- **Back-office branché sur ces services** : boutons « Prêter », « Retour », « Prolonger », « Réserver »,
  « Annuler », « Expédier », « Réceptionner », « Déclarer perdu » et « Déclarer abîmé ». Les refus s'affichent en
  message, avec la règle en cause.
- **Site public** (niveau 3), en Bootstrap, adapté au mobile, avec une navigation selon le rôle :
  - **catalogue** (`/catalogue`, sans connexion) : recherche par titre, contributeur ou ISBN (avec ou sans tirets),
    filtres par type de document et par site, 20 résultats par page ;
  - **fiche édition** : couverture, contributeurs et rôles, autres éditions de l'œuvre, disponibilité par site,
    prochain retour prévu, longueur de la file, et bouton « Réserver » avec choix du site de retrait.
- **Espace adhérent** (`/espace`, `ROLE_MEMBER`) : prêts en cours (échéance, retard signalé, « Prolonger »),
  réservations (position dans la file, statut, date limite de retrait, « Annuler »), pénalités et reste à payer,
  historique des prêts paginé. Toutes les actions passent par `LoanService` et `ReservationService`.
- **Statistiques** (`/admin/statistiques`, bibliothécaires) : taux de rotation sur une période choisie (réseau, par
  site, par type), top 10 des œuvres les plus empruntées, éditions jamais empruntées (paginées), compteurs du
  tableau de bord. Tout est calculé en SQL agrégé.
- **Import Open Library** (niveau 4, bibliothécaires) :
  - **à l'unité** (`/admin/edition/import-isbn`, menu « Import Open Library ») : l'ISBN (10 ou 13 chiffres, avec ou
    sans tirets) est normalisé et sa clé vérifiée, puis Open Library préremplit un formulaire que le bibliothécaire
    corrige avant d'enregistrer. L'œuvre, les auteurs et l'éditeur déjà au catalogue sont réutilisés (et signalés
    « existant ») ;
  - **ISBN déjà au catalogue** : tableau des différences, aucune case cochée par défaut (le catalogue prévaut),
    seuls les champs cochés sont mis à jour. Accessible aussi par « Comparer avec Open Library » sur une fiche ;
  - **par lot** (`/admin/edition/import-batch`, zone de texte ou fichier `.txt`/`.csv`, 50 ISBN au maximum) et en
    console : `php bin/console app:openlibrary:import isbn.txt`. Rapport par ISBN : créée, incomplète (créée et
    marquée « à compléter », champs manquants listés), déjà présente (jamais modifiée), introuvable, ISBN invalide,
    erreur Open Library ;
  - **couvertures** d'Open Library affichées dans le catalogue public ; filtre « À compléter » dans la liste des
    éditions ;
  - **appels respectueux** : User-Agent avec nom de l'application et adresse de contact, timeout de 5 s, au moins
    1 s entre deux appels, réponses en cache (7 jours, 1 jour pour un ISBN inconnu). Une panne d'Open Library
    donne un message clair, sans bloquer le reste du lot.
- **Livraison Docker** (niveau 5) : image FrankenPHP (PHP 8.4 + serveur web), MySQL 8.4. Au démarrage, le conteneur
  attend MySQL, applique les migrations et charge les données de démonstration **seulement si la base est vide**
  (un redémarrage ne les écrase jamais). Environnement `prod`, `APP_SECRET` généré s'il n'est pas fourni, ports
  configurables (`APP_PORT`, `MYSQL_HOST_PORT`). Guide pas à pas : [`INSTALL.md`](INSTALL.md).
- **Tests** (209) : une règle = un cas accepté et un cas refusé, la file FIFO, l'expiration (horloge figée), un test
  de concurrence (deux connexions MySQL sur le même exemplaire), les actions du back-office, la cohérence des
  données de démonstration et les droits d'accès ; au niveau 3, la recherche du catalogue, l'espace adhérent
  (accès, réserver, annuler, prolonger, refus et propriété) et les statistiques (accès, chiffres recoupés avec des
  comptages indépendants) ; au niveau 4, la normalisation des ISBN, le client Open Library (réponses réelles
  enregistrées dans `tests/Fixtures/openlibrary`, rejouées par `MockHttpClient`, aucun appel réseau : fiche
  complète, incomplète, introuvable, timeout, erreur 502, JSON invalide, cache, pause), le rapprochement des noms
  (particules, deux ordres), la création, les différences, le lot, la commande et les écrans.

## Ce qui reste à faire

- **Niveau 2, compléments possibles** : paiement et remise des pénalités depuis une action dédiée (aujourd'hui,
  on modifie la fiche de la pénalité), planification automatique de `app:reservations:expire`.
- **Niveau 3, compléments possibles** : inscription en ligne, paiement en ligne des pénalités, notification
  (email) quand une réservation est prête, graphiques sur la page de statistiques.
- **Niveau 4, compléments possibles** : récupérer la langue et le résumé (API Works, appel supplémentaire),
  distinguer les BD (Open Library ne le fait pas), import par lot en tâche de fond pour de très grandes listes.
- **Niveau 5, compléments possibles** : image de production allégée (sans dépendances de développement, données
  de démonstration chargées par une commande séparée), HTTPS, tâche planifiée pour `app:reservations:expire`.

## Lancer le projet avec Docker (recommandé)

Prérequis : Git et Docker (Docker Desktop + WSL 2 sous Windows). Détails, commandes utiles et dépannage :
[`INSTALL.md`](INSTALL.md).

```powershell
git clone https://github.com/YahyaMoaad/mediatheque-emc.git
cd mediatheque-emc
docker compose up -d --build        # premier lancement : 3 à 5 min ; puis http://localhost:8080
```

Tout remettre à zéro (efface la base) : `docker compose down -v` puis `docker compose up -d --build`.

## Lancer le projet (développement, Windows / PowerShell)

Prérequis : PHP 8.4+ (avec `intl` et `pdo_mysql`), Composer, Docker, Symfony CLI.

```powershell
composer install
docker compose up -d database                          # MySQL 8.4 seul, sur le port 3306
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:fixtures:load -n              # environ 20 s
symfony serve -d                                       # http://127.0.0.1:8000
```

Les variables nécessaires sont listées dans [`.env.example`](.env.example). Mettez vos valeurs dans `.env.local`,
en particulier `OPENLIBRARY_CONTACT_EMAIL` : l'adresse de contact envoyée à Open Library dans le User-Agent.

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
| `adherent@mediatheque.test` | Adhérent (Salma Bennani) | Espace adhérent : 2 prêts en cours (dont 1 en retard) et 1 réservation |

Pour voir un refus de prêt au guichet (« Prêter »), utilisez la carte **`A000115`** (Frédérique Roy) : plus de
50 MAD de pénalités impayées.

Toutes les personnes des données de démonstration sont fictives. Leurs emails utilisent le domaine réservé
`example.com`.
