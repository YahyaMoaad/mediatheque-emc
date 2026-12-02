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

## 2026-12-01 — Niveau 2 : services métier

- **Services** (`src/Service`) : `LoanService` (prêt, retour, prolongation), `ReservationService` (réservation,
  annulation, expiration), `TransferService` (demande, expédition, réception), `IncidentService` (perte,
  dégradation). `CopyAllocator` regroupe ce que plusieurs services partagent : attribution FIFO d'un exemplaire
  libéré, mise de côté, création d'un transfert. Il évite une dépendance circulaire entre réservations et transferts.
- **Exceptions métier** : `BusinessRuleException` et ses sous-classes portent un message en français, affiché tel
  quel au bibliothécaire (message flash du back-office).
- **Horloge injectée** (`Symfony\Component\Clock\ClockInterface`) : toutes les dates métier (prêt, échéance,
  retour, pénalité, mise de côté, expiration) viennent de l'horloge, jamais de `new \DateTimeImmutable()`. Les tests
  figent « aujourd'hui » avec `MockClock`, ce qui rend les retards, pénalités, prolongations et expirations
  déterministes.
- **Paramètres** (`config/services.yaml`) : `app.hold_days` (7 jours de mise de côté) et
  `app.fine_block_threshold_cents` (5 000 centimes, soit 50 MAD).

## 2026-12-01 — Transactions et ordre des verrous

- **Transaction maison** (`TransactionalTrait`) plutôt que `EntityManager::wrapInTransaction()` : avec Doctrine
  ORM 3, `wrapInTransaction()` **ferme l'EntityManager** à la moindre exception, même un simple refus métier. Les
  règles sont donc vérifiées avant toute modification, puis on fait rollback sans fermer l'EntityManager.
- **Verrous pessimistes** : `refresh($entité, PESSIMISTIC_WRITE)` (`SELECT … FOR UPDATE`, puis rechargement des
  valeurs validées), et requêtes DQL avec `setLockMode()` pour la file de réservations.
- **Ordre unique, partout** : **adhérent → exemplaire(s) → file de réservations de l'édition → réservation ou
  transfert concerné**. Deux opérations qui se croisent attendent donc l'une l'autre au lieu de s'interbloquer.
  Exemples : le prêt verrouille l'adhérent puis l'exemplaire ; le retour verrouille l'emprunteur, l'exemplaire, puis
  la file ; l'annulation et l'expiration verrouillent le réservant, puis l'exemplaire, puis la file ; la prolongation
  verrouille la file, ce qui bloque aussi l'insertion concurrente d'une réservation sur la même édition.
- **Attente de verrou ou interblocage** : traduits en `ConcurrentOperationException` (« Une autre opération est en
  cours… Réessayez »). Rien n'est enregistré.
- **Preuve** : `LoanConcurrencyTest`. Une seconde connexion MySQL indépendante tente de prêter un exemplaire déjà
  verrouillé par un premier prêt en cours. Elle attend le verrou, puis elle est refusée ; une nouvelle tentative est
  ensuite refusée par la règle (exemplaire « En prêt »).

## 2026-12-01 — Règles précisées pendant le niveau 2

- **Prêt** : l'exemplaire doit se trouver sur le site du prêt, et être `AVAILABLE` ou mis de côté (`ON_HOLD`) pour
  cet adhérent. Sa réservation passe alors `FULFILLED`. L'échéance est la date du jour + `loanDays`.
- **Pénalité de retard** : calculée avec la formule **de l'abonnement en vigueur au moment du prêt**, celle qui a
  fixé l'échéance. À défaut, c'est la formule actuelle. Si le montant vaut 0 (formule Jeune), aucune pénalité n'est
  créée.
- **Retour** : l'exemplaire reste **sur le site où il est rendu** ; il n'y a pas de retour automatique au site
  propriétaire. S'il est demandé, un transfert « rééquilibrage » se crée depuis la fiche de l'exemplaire. Il va
  ensuite au premier réservant `PENDING` (FIFO sur `createdAt`, puis `id`) : mis de côté sur place, ou envoyé à son
  site de retrait. **La FIFO prime sur le site** : on ne saute pas un réservant parce qu'il retire ailleurs.
- **Prolongation** : autorisée le jour de l'échéance, refusée dès le lendemain. « Personne n'attend » = aucune
  réservation `PENDING` sur l'édition. Une réservation déjà servie par un autre exemplaire ne bloque pas.
- **Réservation inter-sites** : l'exemplaire disponible sur l'autre site est **attribué dès la réservation**
  (`IN_TRANSIT`) et un transfert est créé à l'état « demandé ». Une réservation est aussi refusée si aucun
  exemplaire de l'édition n'est empruntable (tous perdus ou retirés) : la file n'avancerait jamais.
- **Mise de côté** : `holdUntil` = date de mise à disposition + 7 jours. La mise de côté expire quand
  `holdUntil` < aujourd'hui (le dernier jour reste valable). La commande `app:reservations:expire` est à lancer
  chaque jour. Elle traite chaque réservation dans sa propre transaction.
- **Annulation** : une réservation `READY` libère son exemplaire pour le suivant. Une réservation `IN_TRANSIT`
  annulée laisse le transfert se terminer ; à la réception, l'exemplaire passe par la file du site d'arrivée.
- **Perte** : possible aussi pour un exemplaire en rayon (inventaire), sans pénalité. Une réservation qui attendait
  cet exemplaire repasse `PENDING`, en gardant sa place ; les transferts ouverts sont annulés.
- **Dégradation** : l'exemplaire passe « Abîmé » et reste empruntable. La pénalité est **facultative et saisie par
  le bibliothécaire** (pas de barème), facturée à l'emprunteur actuel uniquement et plafonnée au prix de
  remplacement.

## 2026-12-01 — Back-office du niveau 2 et tests

- **Plus de saisie brute** des prêts, réservations, transferts et incidents. Tout passe par des actions qui
  appellent les services. Le statut et la localisation d'un exemplaire sont en lecture seule dans son formulaire.
- **Actions en un clic** (Retour, Prolonger, Annuler, Expédier, Réceptionner, Envoyer à l'autre site) : requêtes
  POST avec un jeton CSRF de session dans l'URL. Les formulaires (Prêter, Réserver, Déclarer perdu/abîmé) ont leur
  propre identifiant de jeton. Le jeton « submit » sans état de la recette Symfony dépend d'un contrôleur JS que
  les pages EasyAdmin ne chargent pas.
- **Site du guichet** : celui du bibliothécaire connecté (`User.site`), proposé par défaut. Pour un retour par un
  compte sans site, c'est le site où se trouve l'exemplaire.
- **Isolation des tests** : `dama/doctrine-test-bundle` exécute chaque test dans une transaction annulée à la fin.
  Les fixtures sont chargées et validées une seule fois dans `tests/bootstrap.php`, avant que DAMA ouvre ses
  connexions. Le test de concurrence s'appuie sur ces données validées, seules visibles d'une seconde connexion.
## 2026-12-01 — Niveau 3 : interface et catalogue public

- **Bootstrap 5 via l'importmap** (`php bin/console importmap:require bootstrap`) : pas de Node ni de build. Le
  CSS et le JS (menu repliable, messages fermables) sont servis par AssetMapper ; `app.css` ne garde que la couleur
  du réseau et les couvertures.
- **Navigation selon le rôle** : Catalogue pour tous ; « Mon espace » pour `ROLE_MEMBER` ; « Back-office » et
  « Statistiques » pour `ROLE_LIBRARIAN`.
- **Recherche** : `LIKE` sur le titre de l'édition, le titre et le titre original de l'œuvre, et le nom ou le prénom
  des contributeurs (de l'œuvre **ou** de l'édition). Chaque mot saisi doit correspondre (« Camus peste »). Un texte
  qui ressemble à un ISBN (tirets et espaces retirés) est cherché sur l'ISBN, en préfixe. Pour ~8 000 documents, un
  index plein texte n'apporte rien de nécessaire ; on pourra l'ajouter si le fonds grossit.
- **Filtre par site** : éditions ayant au moins un exemplaire **présent** sur le site (`currentSite`), hors perdus
  et retirés. C'est ce qui intéresse l'usager : où trouver le document.
- **Disponibilité sur la fiche** : une requête agrégée par site (exemplaires, en rayon, en prêt), plus la date du
  prochain retour prévu et la longueur de la file d'attente.
- **Valeurs inconnues ignorées** : un type ou un site invalide dans l'URL est ignoré, pas d'erreur.
- **Couvertures** : `coverUrl` si renseignée, sinon une vignette par type de support. Les fixtures n'en ont pas
  (ISBN fictifs) ; elles viendront d'Open Library au niveau 4.

## 2026-12-01 — Niveau 3 : espace adhérent

- **Tout passe par les services** : « Prolonger » appelle `LoanService::renew()`, « Annuler »
  `ReservationService::cancel()`, « Réserver » (fiche édition, choix du site de retrait, site principal par défaut)
  `ReservationService::reserve()`. Un refus affiche le message de la règle en cause.
- **Propriété vérifiée par un voter** (`MemberCirculationVoter`) : un adhérent n'agit que sur ses propres prêts et
  réservations (403 sinon). Le voter ne juge pas les règles métier, qui restent dans les services.
- **Boutons toujours visibles** : on ne duplique pas les règles dans les templates pour masquer un bouton ; le service
  explique le refus (prêt en retard, maximum atteint, personne en attente…).
- **CSRF** : un jeton par action et par objet (`member-renew-{id}`, `member-cancel-{id}`, `member-reserve-{id}`),
  stocké en session.
- **Position dans la file** : calculée par une sous-requête (réservations `PENDING` de la même édition créées avant),
  jamais stockée. Elle n'a de sens que pour une réservation en attente ; pour une réservation en transit ou prête, on
  affiche le statut et la date limite de retrait.
- **Pénalités** : consultation seulement. Le paiement se fait à l'accueil (pas de paiement en ligne).
- **Retour après connexion** : le lien « Connectez-vous pour réserver » ramène à la fiche (`_target_path`, chemins
  relatifs au site uniquement).

## 2026-12-01 — Niveau 3 : statistiques

- **Page du back-office** (`/admin/statistiques`, `ROLE_LIBRARIAN`), calculée par `StatisticsService` en SQL
  agrégé (`COUNT`, `SUM`, `GROUP BY`) : aucune ligne n'est chargée une à une en PHP. Les compteurs du tableau de
  bord y sont aussi.
- **Taux de rotation** = prêts **commencés** sur la période ÷ exemplaires du fonds (acquis avant la fin de la
  période, hors retirés). Période choisie par l'utilisateur, jours entiers et bornes incluses ; par défaut les
  12 derniers mois. Des dates inversées sont remises dans l'ordre.
- **Par site : site propriétaire** de l'exemplaire, pour le numérateur comme pour le dénominateur. Un prêt fait à
  Dakhla d'un exemplaire de Talborjt compte pour Talborjt : on mesure l'usage du fonds de chaque médiathèque.
- **Top 10 par œuvre**, toutes éditions confondues, comme décidé pour le modèle (« L'Étranger emprunté X fois »).
- **Jamais empruntés par édition**, toutes périodes confondues : c'est l'édition qu'on met en avant ou qu'on
  désherbe. Les plus anciennes acquisitions d'abord, 20 par page.
- **Données de démonstration** : une édition sur vingt (15 éditions) est une acquisition récente jamais prêtée,
  pour que cette liste ne soit pas vide. La sélection n'utilise pas Faker et ne change pas les adhérents de
  démonstration.

## 2026-12-01 — Niveau 4 : import Open Library

Application de la réponse à la question 5 (Open Library préremplit, le catalogue prévaut).

- **API Books** (`/api/books?bibkeys=ISBN:…&format=json&jscmd=data`) : un seul appel donne le titre, le
  sous-titre, les auteurs (noms complets), l'éditeur, la date, les pages, la couverture et la clé `/books/OL…M`.
  Cette API ne donne pas la langue de façon fiable : on met `fr` par défaut, à vérifier dans le formulaire. Elle ne
  distingue pas les BD : on met le support « Livre » par défaut.
- **Conditions d'Open Library** : un client HTTP dédié (`openlibrary.client`) envoie un User-Agent identifiable
  (`OPENLIBRARY_APP_NAME` et `OPENLIBRARY_CONTACT_EMAIL`, adresse factice dans `.env`, vraie adresse dans
  `.env.local`), avec un timeout de 5 s et une durée maximale de 10 s.
  - **Pas de rafale** : deux vrais appels sont espacés d'au moins `OPENLIBRARY_MIN_INTERVAL_MS` (1 s). La pause est
    gérée par le client, avec l'horloge Symfony (testable). Une réponse servie par le cache n'attend pas.
  - **Cache** : 7 jours pour une fiche trouvée, 1 jour pour un ISBN inconnu (il peut être ajouté entre-temps). Les
    erreurs ne sont jamais mises en cache.
- **Erreurs** : un timeout, une erreur réseau, un code HTTP d'erreur ou un JSON invalide donnent le même message
  (« Open Library ne répond pas pour le moment… ») ; le détail technique part dans les logs. Dans un lot, l'ISBN
  concerné est marqué « Erreur » et les suivants sont traités.
- **ISBN** : on accepte 10 ou 13 chiffres, avec ou sans tirets ni espaces, avec `X` ou `x`. La clé de contrôle est
  vérifiée, et on stocke toujours l'ISBN-13. Un ISBN-10 est converti avec le préfixe 978.
- **Champs obligatoires** : titre, auteurs, éditeur, année et pages. S'il en manque un, la fiche est marquée
  `toComplete` (« à compléter »). La couverture est facultative. Le drapeau se décoche à la main, car le
  bibliothécaire peut savoir qu'une donnée n'existe pas.
- **Textes en Unicode composé (NFC)** : Open Library envoie parfois les accents décomposés (« e » + accent
  combinant). On les recompose avant de les stocker, sinon la recherche et les comparaisons échouent.
- **Sous-titre** : il fait partie du titre de l'édition (« La nuit sacrée : roman »). L'œuvre est recherchée par le
  titre seul.
- **Rapprochement des noms** (correction validée le 2026-12-01, à cause des noms à particule du fonds : Tahar Ben
  Jelloun, Ibn Battuta, Antoine de Saint-Exupéry…) :
  - **Réutilisation, sans découpage** : le nom complet normalisé d'Open Library (minuscules, sans accents ni
    ponctuation) est comparé à « prénom nom » **et** à « nom prénom » de chaque contributeur existant. Les données
    de démonstration rangent Saint-Exupéry en nom « Saint-Exupéry » et prénom « Antoine de » : il est quand même
    retrouvé. Si Open Library ne donne que le nom (« Ben Jelloun »), le contributeur est réutilisé seulement si
    un seul contributeur porte ce nom.
  - **Création, avec découpage** : le dernier mot est le nom de famille. Les particules qui le précèdent (ben, ibn,
    el, al, de, du, des, le, la, van, von, da, di) en font partie : « Antoine de Saint-Exupéry » donne Antoine /
    de Saint-Exupéry, et « Ibn Battuta » donne un nom sans prénom. Le formulaire signale « existant » ou
    « nouveau » pour chaque auteur avant l'enregistrement.
  - **Éditeur** : on ignore les préfixes « Éditions », « Éditions du / de la / des » (« Editions du Seuil » =
    « Seuil »).
  - **Œuvre** : elle est réutilisée si elle a le même titre (ou titre original) normalisé **et** le même premier
    auteur. Sinon, on crée une nouvelle œuvre avec les auteurs dans l'ordre d'Open Library. Les auteurs d'une œuvre
    réutilisée ne sont pas modifiés.
- **ISBN déjà au catalogue** : on compare titre, auteurs, éditeur, année, pages et couverture. Une différence
  limitée à la casse, aux accents ou à la ponctuation est ignorée, et un champ vide côté Open Library n'est jamais
  proposé, pour ne rien effacer. Aucune case n'est cochée par défaut. Remplacer les auteurs modifie l'œuvre, donc
  toutes ses éditions ; l'écran le rappelle. Valider enregistre aussi `openLibraryKey`.
- **Lot** : 50 ISBN au maximum (au-delà, environ une minute d'attente à cause de la pause, et un risque de
  dépasser le délai d'une requête web) ; la commande `app:openlibrary:import` applique la même limite. Les lignes
  vides et celles commençant par `#` sont ignorées. Pour un CSV, on lit la première colonne. Un même ISBN écrit
  deux fois (avec ou sans tirets, ISBN-10 ou 13) n'est traité qu'une fois.
  - Les fiches sont créées sans relecture : celles qui ont des champs manquants sont marquées « à compléter ».
  - Une fiche déjà présente n'est **jamais** modifiée par un lot : la mise à jour se fait fiche par fiche (bouton
    « Comparer avec Open Library »), parce que c'est au bibliothécaire de choisir.
  - Un ISBN introuvable renvoie vers la saisie manuelle.
- **Tests sans réseau** : de vraies réponses, enregistrées le 2026-12-01, sont stockées dans
  `tests/Fixtures/openlibrary/`. Elles couvrent une fiche complète, une fiche sans année ni pages, un livre à
  quatre auteurs, un ISBN inconnu et des accents décomposés. En environnement de test,
  `framework.http_client.mock_response_factory` remplace **tout** client HTTP : un test ne peut pas appeler
  Internet par erreur.

## 2026-12-02 — Niveau 5 : livraison avec Docker

- **Une commande** : `docker compose up -d --build` construit l'image, démarre MySQL puis l'application. Le
  service `app` attend que MySQL soit « healthy » (healthcheck porté à 20 essais pour le premier démarrage, plus
  lent), et son script d'entrée revérifie la connexion (60 essais de 2 s) avant de continuer.
- **FrankenPHP plutôt que php-fpm + nginx** : un seul conteneur contient PHP 8.4 et le serveur web (Caddy). C'est
  l'image mise en avant par la documentation Symfony ; elle fournit `install-php-extensions`. Avec php-fpm + nginx, il
  faudrait deux conteneurs, une configuration nginx et un volume partagé pour `public/` : plus de pièces, sans gain
  pour une démonstration. HTTP simple sur le port 80 du conteneur (`auto_https off`), publié sur `APP_PORT` (8080 par
  défaut, pour éviter les conflits avec un serveur web local sur 80 ou `symfony serve` sur 8000).
- **Environnement `prod` pour servir l'application** : pas de barre de debug ni de messages d'erreur détaillés,
  conteneur et assets compilés (`asset-map:compile` à la construction), journaux JSON sur la sortie d'erreur
  (`docker compose logs app`). Mais **les dépendances de développement sont installées dans l'image** : les
  fixtures (DoctrineFixturesBundle, Faker) et PHPUnit doivent pouvoir tourner dans le conteneur. Les fixtures sont
  chargées avec le noyau `dev` sans debug (`--env=dev --no-debug`) : le bundle reste réservé à dev/test dans
  `config/bundles.php`. Compromis assumé : l'image est plus lourde qu'une vraie image de production, ce qui est
  acceptable pour une démonstration.
- **Données de démonstration seulement sur une base vide** : `docker/php/db-has-data.php` compte les lignes de
  `app_user`. Comme `doctrine:fixtures:load` vide les tables, une erreur de cette vérification arrête le démarrage
  au lieu de charger : un redémarrage ne peut jamais effacer des données.
- **APP_SECRET** : jamais commité. Si la variable `APP_SECRET` n'est pas fournie, le script d'entrée en génère une
  (`random_bytes`) au premier démarrage et la garde dans le volume `app_share` (`var/share/app_secret`). Les
  sessions survivent donc aux redémarrages ; `docker compose down -v` la régénère.
- **Workflow de développement conservé** : `compose.override.yaml` publie toujours MySQL sur `MYSQL_HOST_PORT`
  (3306) ; pour `symfony serve`, on ne démarre que `docker compose up -d database`. Les deux modes partagent le
  volume MySQL : `down -v` efface aussi la base de développement (signalé dans `INSTALL.md`).
- **Tests dans le conteneur** : le conteneur exporte `APP_ENV=prod`, que `KernelTestCase` lit dans `$_ENV` avant
  `$_SERVER`. `phpunit.dist.xml` force donc aussi `<env name="APP_ENV" value="test">`.
- **Fins de ligne** : `.gitattributes` force LF pour `*.sh` et `Dockerfile`, et l'image retire les `\r` du script
  d'entrée par sécurité (copie obtenue sans Git, éditeur Windows).
- **Fuseau horaire** : `Africa/Casablanca` dans la configuration PHP du conteneur (sinon UTC par défaut) : les dates
  de prêt, d'échéance et de retard sont calculées à l'heure des médiathèques.
