# Modèle de données

Réseau de deux médiathèques : catalogue (œuvres, éditions, exemplaires), adhérents et formules, prêts,
réservations, pénalités, transferts entre sites, comptes utilisateurs.
Les décisions et hypothèses datées sont dans [`DECISIONS.md`](DECISIONS.md).

## Diagramme

```mermaid
erDiagram
    WORK ||--o{ EDITION : "se décline en"
    PUBLISHER |o--o{ EDITION : "publie"
    EDITION ||--o{ COPY : "possède"
    WORK |o--o{ CONTRIBUTION : "crédite"
    EDITION |o--o{ CONTRIBUTION : "crédite"
    CONTRIBUTOR ||--o{ CONTRIBUTION : "intervient"
    SITE ||--o{ COPY : "rattache / héberge"
    COPY ||--o{ TRANSFER : "circule"
    SITE ||--o{ TRANSFER : "départ / arrivée"
    MEMBERSHIP_PLAN ||--o{ SUBSCRIPTION : "définit"
    MEMBER ||--o{ SUBSCRIPTION : "souscrit"
    SITE ||--o{ MEMBER : "site principal"
    MEMBER ||--o{ LOAN : "emprunte"
    COPY ||--o{ LOAN : "est prêté"
    LOAN ||--o{ LOAN_RENEWAL : "prolongé par"
    MEMBER ||--o{ RESERVATION : "réserve"
    EDITION ||--o{ RESERVATION : "file d'attente"
    SITE ||--o{ RESERVATION : "site de retrait"
    COPY |o--o{ RESERVATION : "mis de côté"
    RESERVATION |o--o| TRANSFER : "déclenche"
    MEMBER ||--o{ FINE : "doit"
    LOAN |o--o{ FINE : "génère"
    COPY ||--o{ COPY_INCIDENT : "subit"
    LOAN |o--o{ COPY_INCIDENT : "pendant"
    COPY_INCIDENT |o--o| FINE : "facture"
    USER |o--o| MEMBER : "compte en ligne"
    SITE |o--o{ USER : "site du bibliothécaire"

    WORK {
        int id PK
        string title
        string originalTitle "nullable"
        string originalLanguage "nullable, ISO 639-1"
        smallint firstPublishedYear "nullable"
        text summary "nullable"
    }
    EDITION {
        int id PK
        int work_id FK
        int publisher_id FK "nullable"
        string mediaType "BOOK, COMIC, DVD"
        string title "titre de cette édition"
        string isbn13 UK "nullable (DVD sans ISBN)"
        smallint publishedYear "nullable"
        string language "ISO 639-1"
        int pages "nullable"
        int durationMinutes "nullable (DVD)"
        string coverUrl "nullable"
        string openLibraryKey "nullable (niveau 4)"
        bool toComplete "import Open Library incomplet"
    }
    PUBLISHER {
        int id PK
        string name UK
    }
    CONTRIBUTOR {
        int id PK
        string lastName
        string firstName "nullable"
    }
    CONTRIBUTION {
        int id PK
        int contributor_id FK
        int work_id FK "nullable, XOR edition_id"
        int edition_id FK "nullable, XOR work_id"
        string role "AUTHOR, SCRIPTWRITER, ARTIST, ..."
        smallint position "ordre d'affichage"
    }
    SITE {
        int id PK
        string code UK
        string name
        string address
    }
    COPY {
        int id PK
        int edition_id FK
        int home_site_id FK "site propriétaire"
        int current_site_id FK "localisation réelle"
        string barcode UK
        string shelfMark "cote"
        string status "AVAILABLE, ON_LOAN, ON_HOLD, IN_TRANSIT, LOST, WITHDRAWN"
        string physicalState "GOOD, WORN, DAMAGED"
        int replacementPriceCents
        date acquiredOn
        int version "verrou optimiste"
    }
    TRANSFER {
        int id PK
        int copy_id FK
        int from_site_id FK
        int to_site_id FK
        int reservation_id FK "nullable"
        string reason "RESERVATION, REBALANCING, RETURN_HOME"
        string status "REQUESTED, IN_TRANSIT, RECEIVED, CANCELLED"
        datetime requestedAt
        datetime shippedAt "nullable"
        datetime receivedAt "nullable"
    }
    MEMBERSHIP_PLAN {
        int id PK
        string code UK
        string name
        smallint maxLoans
        smallint loanDays
        smallint maxRenewals
        smallint maxReservations
        int annualFeeCents
        int dailyFineCents
        int fineCapCents "plafond par prêt"
        bool active
    }
    MEMBER {
        int id PK
        int home_site_id FK
        string cardNumber UK
        string firstName
        string lastName
        date birthDate "nullable"
        string email "nullable"
        string phone "nullable"
        string address
        datetime registeredAt
    }
    SUBSCRIPTION {
        int id PK
        int member_id FK
        int plan_id FK
        date startsOn
        date endsOn
        int paidCents
    }
    LOAN {
        int id PK
        int copy_id FK
        int member_id FK
        int checkout_site_id FK
        int return_site_id FK "nullable"
        datetime loanedAt
        date dueOn "figée au prêt"
        datetime returnedAt "nullable"
        smallint renewalCount
        string status "ONGOING, RETURNED, LOST"
    }
    LOAN_RENEWAL {
        int id PK
        int loan_id FK
        datetime renewedAt
        date previousDueOn
        date newDueOn
    }
    RESERVATION {
        int id PK
        int member_id FK
        int edition_id FK
        int pickup_site_id FK
        int copy_id FK "nullable, exemplaire attribué"
        datetime createdAt "ordre FIFO"
        string status "PENDING, IN_TRANSIT, READY, FULFILLED, CANCELLED, EXPIRED"
        datetime readyAt "nullable"
        date holdUntil "nullable, fin de mise de côté"
    }
    FINE {
        int id PK
        int member_id FK
        int loan_id FK "nullable"
        string type "LATE, LOST, DAMAGED"
        int amountCents
        datetime createdAt
        datetime paidAt "nullable"
        datetime waivedAt "nullable, remise gracieuse"
    }
    COPY_INCIDENT {
        int id PK
        int copy_id FK
        int loan_id FK "nullable"
        int fine_id FK "nullable"
        string type "LOST, DAMAGED"
        text description
        datetime declaredAt
    }
    USER {
        int id PK
        int member_id FK "nullable, unique"
        int site_id FK "nullable"
        string email UK
        string password "haché"
        json roles "ROLE_MEMBER, ROLE_LIBRARIAN, ROLE_ADMIN"
        bool active
    }
```

Rôles de contribution : `AUTHOR`, `SCRIPTWRITER` (scénariste), `ARTIST` (dessinateur), `COLORIST`, `ILLUSTRATOR`,
`TRANSLATOR`, `DIRECTOR` (réalisateur), `ACTOR`, `COMPOSER`, `PREFACE` (préfacier).

## Choix de conception

### Catalogue : œuvre, édition, exemplaire
- **`Work`** : l'œuvre intellectuelle (« L'Étranger »).
- **`Edition`** : une publication précise (Folio 1972, traduction anglaise, DVD…). Elle porte l'ISBN, l'éditeur,
  l'année, la langue et le **type de support** (livre, BD, DVD).
- **`Copy`** : l'objet physique, identifié par un code-barres.

Le type de support est sur l'édition, car une même œuvre peut exister sur plusieurs supports. Une adaptation
(BD ou film tiré d'un roman) est en revanche une **autre œuvre**, avec d'autres créateurs.
L'éditeur est une entité (`Publisher`) pour éviter les doublons (« Gallimard » / « Éditions Gallimard ») et
faciliter le rapprochement avec Open Library.

Une édition créée depuis Open Library avec des champs manquants est marquée `toComplete` (« à compléter ») ; un
bibliothécaire la décoche une fois la fiche complétée. `openLibraryKey` garde l'origine des données.

### Contributeurs
L'association `Contribution(contributeur, rôle, position)` gère plusieurs auteurs ordonnés et plusieurs rôles.
Elle est rattachée **soit à l'œuvre** (auteur, scénariste, dessinateur, réalisateur), **soit à l'édition**
(traducteur, illustrateur de couverture, préfacier). Une contrainte `CHECK` garantit qu'exactement un des deux est
renseigné. Doctrine ne la génère pas : elle est ajoutée à la main dans la migration (MySQL 8 applique les `CHECK`).

### Exemplaire : statut et état physique sont distincts
- `status` indique où en est la circulation : disponible, prêté, mis de côté, en transit, perdu, retiré.
- `physicalState` indique l'état physique : bon, usé, abîmé. Un exemplaire abîmé peut rester empruntable.
  (Le nom `condition` est évité : c'est un mot réservé de MySQL.)
- `homeSite` est le site propriétaire, `currentSite` la localisation réelle. Les deux sont nécessaires pour les
  transferts et le retour au site d'origine.

### Transferts
Chaque transfert est historisé (`Transfer`) avec son statut et ses dates : on sait à tout moment ce qui circule entre
les sites. Un transfert peut être déclenché par une réservation.

### Adhérents, formules et abonnements
- `MembershipPlan` porte toutes les règles chiffrées : quota de prêts, durée de prêt (une seule par formule, tous
  supports confondus), nombre de prolongations et de réservations, tarif journalier de pénalité et plafond.
- `Subscription` est une période (début, fin) qui lie un adhérent à une formule. L'historique est conservé ;
  l'abonnement actif est celui qui couvre la date du jour.
- `birthDate` est facultative, pour limiter les données personnelles collectées.

### Prêts et prolongations
- La date de retour est calculée au moment du prêt et **figée** dans `Loan` : changer de formule ne modifie pas
  les prêts en cours.
- `renewalCount` est dénormalisé pour vérifier la règle sous verrou ; `LoanRenewal` garde l'historique.
- Une prolongation ajoute `loanDays` à l'échéance actuelle. Elle est refusée si le prêt est en retard, si le
  maximum est atteint ou si une réservation attend l'édition.

### Réservations
- Il y a une file par **édition**, ordonnée par `createdAt` (FIFO). La position dans la file est calculée, pas stockée.
- Quand un exemplaire est rendu, la première réservation `PENDING` le reçoit (`copy_id`) et passe `READY`, avec
  `holdUntil` (fin de la mise de côté). Elle passe `IN_TRANSIT` si le site de retrait est différent.
- Un adhérent ne peut pas avoir deux réservations actives sur la même édition, ni réserver une édition qu'il a déjà
  en prêt. Le quota `maxReservations` de sa formule s'applique.

### Pénalités et incidents
- `Fine` est une dette (retard, perte, dégradation) qui peut être payée ou remise.
- La pénalité de retard est **créée au retour** : jours de retard × `dailyFineCents`, plafonnée à `fineCapCents`.
  Pour un prêt en cours, le retard est calculé à l'affichage, pas stocké.
- `CopyIncident` trace une perte ou une dégradation, même constatée hors prêt (en rayon). Il peut générer une `Fine`.
- La perte est déclarée **manuellement** par un bibliothécaire : le prêt passe `LOST`, l'exemplaire passe `LOST`,
  et une pénalité `LOST` égale à `replacementPriceCents` est créée.

### Comptes et rôles
`User` (authentification, rôles) est séparé de `Member` (fiche adhérent). Un bibliothécaire n'est pas adhérent, et
un adhérent inscrit au guichet peut ne pas avoir de compte en ligne. Le lien est facultatif des deux côtés.
Le site d'un bibliothécaire est renseigné sur `User.site`.

### Concurrence
- **Prêt** : transaction avec `SELECT … FOR UPDATE` sur l'exemplaire **et** sur l'adhérent. Verrouiller l'adhérent
  empêche deux prêts simultanés de dépasser `maxLoans`.
- **Retour** : l'attribution au premier réservant se fait sous verrou (exemplaire + réservations `PENDING` de
  l'édition), pour qu'un exemplaire ne serve jamais deux réservations.
- `Copy.version` ajoute un verrou optimiste pour les modifications concurrentes faites depuis le back-office.

### Conventions techniques
- Montants en **centimes entiers** de dirham (MAD), jamais en `float`.
- Énumérations : enums PHP (backed enums) stockées en colonnes `string`, pas de type `ENUM` MySQL.
  Ajouter une valeur ne demande alors pas de migration.
- La table `USER` est nommée avec des guillemets ou préfixée dans le mapping Doctrine (`user` est un mot-clé SQL).
