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

## 2026-11-30 — Questions à trancher

### Deux éditions d'un même roman sont-elles la même œuvre ?
**Oui.** Elles partagent la même `Work`, traductions comprises : la langue et le traducteur sont portés par
l'édition. Une adaptation (BD ou film tiré d'un roman) est en revanche une **autre œuvre**, car ses créateurs sont
différents.
*Justification* : la recherche et les statistiques se font par œuvre (« L'Étranger » emprunté X fois, toutes
éditions confondues), tout en gardant l'ISBN et l'éditeur propres à chaque édition.

### Un adhérent peut-il réserver un document disponible uniquement dans l'autre site ?
**Oui.** L'adhérent choisit son site de retrait. Si un exemplaire est disponible dans l'autre site, un transfert est
créé : la réservation passe `IN_TRANSIT`, puis `READY` à réception. On ne peut pas réserver une édition dont un
exemplaire est disponible en rayon sur le site de retrait : il suffit de venir l'emprunter.
*Justification* : l'intérêt d'un réseau est de partager le fonds, et le sujet demande de faire circuler les exemplaires.

### Combien de temps un document réservé reste-t-il mis de côté une fois revenu ?
**7 jours calendaires** après la mise à disposition (`readyAt`), valeur paramétrable. Passé ce délai, la réservation
expire et l'exemplaire est attribué au réservant suivant, ou remis en rayon.
*Justification* : le délai couvre un week-end et les horaires réduits d'une médiathèque de quartier, sans bloquer
la file trop longtemps.

### Comment représenter les auteurs multiples, les traducteurs, les illustrateurs ?
Entité `Contributor` et association `Contribution` portant un **rôle** (enum : auteur, scénariste, dessinateur,
coloriste, illustrateur, traducteur, réalisateur, acteur, compositeur, préfacier) et une **position** (ordre
d'affichage). La contribution est rattachée **soit à l'œuvre** (auteur, scénariste, réalisateur…), **soit à
l'édition** (traducteur, illustrateur de couverture, préfacier). Une contrainte `CHECK` « exactement un des deux »
est ajoutée à la main dans la migration.
*Justification* : l'auteur ne doit pas être dupliqué sur chaque édition, mais le traducteur dépend de l'édition.

### Que faire quand Open Library renvoie des données incomplètes ou différentes du catalogue ?
Open Library sert uniquement à **préremplir** : rien n'est écrit sans validation d'un bibliothécaire.
- Les champs manquants restent vides et sont signalés « à compléter ».
- Si l'ISBN existe déjà au catalogue, on affiche les différences et le bibliothécaire choisit champ par champ.
  Par défaut, la donnée du catalogue prévaut.
- Avant de créer un contributeur ou un éditeur, on propose ceux qui existent déjà (rapprochement sur le nom normalisé).
- Import par lot : un rapport par ISBN (créé, déjà présent, introuvable, incomplet). Un ISBN introuvable passe en
  saisie manuelle.
- `openLibraryKey` garde la trace de l'origine de la fiche.

*Justification* : le catalogue validé par les bibliothécaires est la référence ; une source externe ne doit pas le
dégrader silencieusement.

## 2026-11-30 — Choix de modélisation

- **Réservation par édition**, pas par œuvre : la file est simple et déterministe, et l'adhérent sait exactement ce
  qu'il recevra.
- **Éditeur en entité** `Publisher` : évite les doublons et facilite le rapprochement avec Open Library.
- **Une seule durée de prêt par formule**, tous supports confondus : c'est plus simple, et une durée par support
  pourra être ajoutée plus tard.
- **Tarif de pénalité dans la formule** (`dailyFineCents`, `fineCapCents`) : une formule peut ainsi ne pas avoir de
  pénalités (par exemple une formule Jeune).
- **Devise : dirham (MAD)**, montants stockés en centimes entiers.
- **Statut et état physique de l'exemplaire séparés** (`status` / `physicalState`). `condition` est évité, car c'est
  un mot réservé de MySQL.
- **`Member.birthDate` facultative**, pour limiter les données personnelles.
- **Enums PHP (backed enums) stockées en colonnes `string`**, pas d'`ENUM` MySQL : ajouter une valeur ne demande pas
  de migration de type.

## 2026-11-30 — Règles métier (hypothèses du niveau 2)

- **Abonnement actif obligatoire** : sans abonnement couvrant la date du jour, pas de prêt, de prolongation ni de
  réservation. Le retour reste toujours possible.
- **Blocage pour impayés** : prêt refusé si les pénalités impayées (ni payées ni remises) atteignent **50 MAD**.
- **Prolongation** : ajoute `loanDays` à l'échéance actuelle (pas à la date du jour). Elle est refusée si le prêt est
  en retard, si `maxRenewals` est atteint ou si une réservation attend l'édition.
- **Réservations** : pas deux réservations actives sur la même édition pour un adhérent, pas de réservation d'une
  édition qu'il a déjà en prêt, et respect de `maxReservations`.
- **Pénalité de retard** : créée au retour, égale aux jours de retard × `dailyFineCents`, plafonnée à `fineCapCents`.
  Pour un prêt en cours, le retard est calculé à l'affichage, pas stocké. **Jours calendaires** : les jours de
  fermeture ne sont pas gérés.
- **Perte** : déclarée **manuellement** par un bibliothécaire, sans passage automatique en perte après X jours de
  retard. Le prêt passe `LOST`, l'exemplaire passe `LOST`, et une pénalité `LOST` égale à `replacementPriceCents`
  est créée.

## 2026-11-30 — Concurrence

- **Prêt** : transaction avec `SELECT … FOR UPDATE` sur l'exemplaire **et** sur l'adhérent. Sans verrou sur
  l'adhérent, deux prêts simultanés pourraient dépasser `maxLoans`.
- **Retour** : l'attribution au premier réservant se fait sous verrou (exemplaire + réservations `PENDING` de
  l'édition), pour qu'un exemplaire ne serve jamais deux réservations.
- **Back-office** : verrou optimiste (`Copy.version`) contre les modifications concurrentes d'un exemplaire.
## 2026-11-30 — Schéma initial : points techniques

- **CHECK écrit à la main** : `chk_contribution_target` (`(work_id IS NULL) <> (edition_id IS NULL)`) est ajouté dans la
  migration initiale, car Doctrine/DBAL ne génère ni ne compare les contraintes `CHECK`. `migrations:diff` reste
  donc vide après le migrate. La même règle est vérifiée côté PHP (`Assert\Callback` sur `Contribution`) pour
  afficher un message clair dans les formulaires.
- **Pas de `ON DELETE` sur `contribution.work_id` et `contribution.edition_id`** : MySQL interdit les actions
  référentielles (`CASCADE`, `SET NULL`) sur une colonne utilisée dans un `CHECK`. Supprimer une œuvre ou une édition
  demande donc de supprimer d'abord ses contributions (dans un service, plus tard).
- **Table `app_user`** pour l'entité `User` (`user` est un mot-clé SQL). Doctrine protège automatiquement `member`
  par des guillemets (mot-clé MySQL 8).
- **Rôles** : tout compte a `ROLE_USER` ; `ROLE_MEMBER`, `ROLE_LIBRARIAN` et `ROLE_ADMIN` sont attribués
  explicitement, et `ROLE_ADMIN` hérite de `ROLE_LIBRARIAN` (`role_hierarchy`). Un bibliothécaire sans fiche
  adhérent n'a donc pas accès à l'espace adhérent.
- **Verrou optimiste** : `Copy.version` (`#[ORM\Version]`, type explicitement `integer`, exigé par Doctrine ORM 3).
## 2026-11-30 — Données de démonstration (fixtures)

- **Reproductibles** : Faker `fr_FR` avec une graine fixe par classe de fixtures. Les dates sont calculées par
  rapport au jour du chargement, si bien que les retards et les abonnements actifs restent cohérents quel que soit
  ce jour.
- **Cohérentes par construction** : chaque exemplaire reçoit une frise de prêts sans chevauchement. Les prêts en
  cours respectent `maxLoans`, et les réservations respectent `maxReservations`. Un prêt n'est accordé qu'avec un
  abonnement couvrant sa date. Le statut des exemplaires correspond aux prêts et aux réservations. Un test
  (`FixturesConsistencyTest`) vérifie ces invariants.
- **Œuvres réelles, ISBN fictifs** : environ 60 œuvres réelles avec leurs vrais auteurs, et des traducteurs
  indiqués seulement quand l'attribution est sûre. Les ISBN sont générés par Faker (somme de contrôle valide, mais
  fictifs), pour ne pas risquer d'attribuer un vrai ISBN à la mauvaise édition. Les vrais ISBN viendront de l'import
  Open Library (niveau 4).
- **Personnes fictives** : les noms des adhérents sont des combinaisons aléatoires de prénoms et de noms courants.
  Les emails utilisent `example.com`, un domaine réservé.
- **Un adhérent volontairement bloqué** (perte impayée de plus de 50 MAD), pour la démonstration du niveau 2. Les
  autres restent sous le seuil.

## 2026-11-30 — Back-office (EasyAdmin 5)

- **Accès** : `/admin` est réservé à `ROLE_LIBRARIAN` (`access_control`). Les formules (règles de prêt) et les
  utilisateurs sont réservés à `ROLE_ADMIN`, via les permissions de toutes leurs actions ; leurs entrées de menu
  sont masquées pour les autres.
- **Libellés des enums** : les enums implémentent `TranslatableInterface` et renvoient leur libellé français. Il
  n'y a donc pas de fichier de traduction à maintenir, et EasyAdmin les affiche en français dans les listes, les
  formulaires et les filtres.
- **Limite assumée au niveau 1** : prêts, retours et réservations se saisissent en CRUD brut, sans contrôle des
  règles. Au niveau 2, ces opérations passeront par des services dédiés (transactions et verrous), et les actions
  du back-office les appelleront.
- **Mots de passe** : saisis dans un champ non mappé et hachés avant l'enregistrement. Laisser le champ vide en
  modification conserve le mot de passe actuel.