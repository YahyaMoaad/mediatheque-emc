# Installation avec Docker

Ce guide installe et lance l'application complète (PHP 8.4 + serveur web FrankenPHP, MySQL 8.4) avec **une seule
commande**. Il n'est pas nécessaire d'installer PHP, Composer ou MySQL sur la machine.

## 1. Prérequis

| Outil | Version | Remarque |
|---|---|---|
| Git | toute version récente | <https://git-scm.com/downloads> |
| Docker Desktop (Windows, macOS) ou Docker Engine + plugin Compose (Linux) | Compose v2 ou plus | <https://docs.docker.com/get-docker/> |
| WSL 2 (Windows uniquement) | — | Docker Desktop le propose à l'installation ; sinon `wsl --install` dans un PowerShell administrateur, puis redémarrer |

Prévoir environ **2 Go** d'espace disque (images Docker) et une connexion Internet pour la première installation.

Vérifier que Docker fonctionne :

```powershell
docker --version
docker compose version
docker run --rm hello-world
```

## 2. Installation

```powershell
git clone https://github.com/YahyaMoaad/mediatheque-emc.git
cd mediatheque-emc
docker compose up -d --build
```

C'est tout. Au premier lancement (3 à 5 minutes selon la connexion) :

1. l'image de l'application est construite : extensions PHP, dépendances Composer, assets compilés ;
2. MySQL démarre ;
3. le conteneur `app` attend MySQL, applique les migrations, puis **charge les données de démonstration
   seulement si la base est vide** ;
4. le serveur web démarre.

Suivre le démarrage :

```powershell
docker compose logs -f app
```

L'application est prête quand la ligne `[entrypoint] Application prête sur http://localhost:8080` apparaît
(`Ctrl+C` pour quitter les logs, l'application continue de tourner).

Les redémarrages suivants (`docker compose up -d`, redémarrage de la machine) **conservent les données** : le journal
affiche alors « Base déjà remplie : données existantes conservées ».

## 3. Utilisation

| Page | URL |
|---|---|
| Accueil | <http://localhost:8080/> |
| Catalogue public | <http://localhost:8080/catalogue> |
| Connexion | <http://localhost:8080/login> |
| Espace adhérent | <http://localhost:8080/espace> |
| Back-office | <http://localhost:8080/admin> |
| Statistiques | <http://localhost:8080/admin/statistiques> |

### Comptes de démonstration

Mot de passe **`demo1234`** pour les trois comptes.

| Email | Rôle |
|---|---|
| `admin@mediatheque.test` | Administrateur : tout le back-office |
| `biblio@mediatheque.test` | Bibliothécaire (site Talborjt) : back-office sauf formules et utilisateurs |
| `adherent@mediatheque.test` | Adhérent : espace adhérent (prêts, réservations, pénalités) |

Pour voir un refus de prêt au guichet, utiliser la carte **`A000115`** (plus de 50 MAD d'impayés).

## 4. Commandes utiles

Toutes les commandes se lancent depuis le dossier du projet.

| Besoin | Commande |
|---|---|
| État des conteneurs | `docker compose ps` |
| Logs de l'application | `docker compose logs -f app` |
| Logs de MySQL | `docker compose logs -f database` |
| Arrêter (données conservées) | `docker compose stop` |
| Relancer | `docker compose up -d` |
| Reconstruire après une mise à jour du code (`git pull`) | `docker compose up -d --build` |
| Console Symfony | `docker compose exec app php bin/console` |
| Expirer les réservations non retirées | `docker compose exec app php bin/console app:reservations:expire` |
| Import Open Library en lot | `docker compose exec app php bin/console app:openlibrary:import fichier.txt` |
| Shell dans le conteneur | `docker compose exec app sh` |

### Tout remettre à zéro

Supprime les conteneurs **et les données** (base MySQL, secret de l'application), puis réinstalle avec des
données de démonstration neuves :

```powershell
docker compose down -v
docker compose up -d --build
```

### Lancer les tests dans le conteneur

Les tests utilisent une base séparée (`app_test`) ; l'application et ses données ne sont pas touchées.

```powershell
docker compose exec app sh -c "php bin/console doctrine:database:create --env=test --if-not-exists && php bin/console doctrine:migrations:migrate -n --env=test && php bin/phpunit"
```

Résultat attendu : `OK (209 tests, ...)`, en moins d'une minute. Aucun test n'appelle Internet.

## 5. Configuration (facultatif)

Les valeurs par défaut conviennent pour une démonstration. Pour les changer, définir les variables dans le
terminal avant la commande (docker compose ne lit pas `.env.local`, et `.env` est versionné : ne pas le modifier) :

```powershell
# PowerShell
$env:APP_PORT = "8090"; docker compose up -d
```

```bash
# bash
APP_PORT=8090 docker compose up -d
```

| Variable | Défaut | Rôle |
|---|---|---|
| `APP_PORT` | `8080` | Port de l'application sur la machine |
| `MYSQL_HOST_PORT` | `3306` | Port de MySQL sur la machine (outil SQL, développement) |
| `MYSQL_PASSWORD`, `MYSQL_ROOT_PASSWORD` | valeurs de démo | Mots de passe MySQL (à fixer **avant** le premier lancement, sinon `down -v`) |
| `APP_SECRET` | généré | Secret Symfony ; s'il est vide, il est généré au premier démarrage et conservé dans le volume `app_share` |
| `OPENLIBRARY_CONTACT_EMAIL` | `contact@example.com` | Adresse de contact envoyée à Open Library dans le User-Agent |

Aucun secret n'est stocké dans le dépôt : voir [`.env.example`](.env.example).

## 6. Dépannage

**« Bind for 0.0.0.0:8080 failed: port is already allocated »** (ou 3306)
Un autre programme utilise ce port (souvent un MySQL local sur 3306, ou un autre serveur web sur 8080). Choisir un
autre port :

```powershell
$env:APP_PORT = "8090"; $env:MYSQL_HOST_PORT = "3307"; docker compose up -d
```

Pour trouver le programme : `netstat -ano | findstr :3306` (Windows) ou `lsof -i :3306` (macOS/Linux).

**« error during connect » / « Cannot connect to the Docker daemon » / « The system cannot find the file specified »**
Docker n'est pas démarré. Lancer Docker Desktop et attendre « Engine running », puis relancer la commande. Sous
Windows, si Docker Desktop signale WSL : `wsl --update`, puis redémarrer.

**Le premier lancement est très long ou s'interrompt (« TLS handshake timeout », « i/o timeout »)**
La première construction télécharge les images (PHP, MySQL), les paquets Composer et les assets JavaScript.
Relancer simplement `docker compose up -d --build` : les étapes déjà faites sont en cache. Les lancements suivants
prennent quelques secondes.

**`exec docker/php/docker-entrypoint.sh: no such file or directory`, ou `/bin/sh^M: bad interpreter`**
Le script a été extrait avec des fins de ligne Windows (CRLF). Le dépôt force LF (`.gitattributes`) et l'image
convertit le fichier à la construction ; le problème ne vient donc que d'une copie modifiée à la main ou obtenue
sans Git (archive ZIP). Le plus sûr est de recloner :

```powershell
git config --global core.autocrlf input
git clone https://github.com/YahyaMoaad/mediatheque-emc.git mediatheque-propre
cd mediatheque-propre
docker compose up -d --build
```

**Le conteneur `app` redémarre en boucle ou s'arrête**
Lire la cause : `docker compose logs app`. Si MySQL est en cause (« MySQL injoignable »), vérifier
`docker compose logs database`. Si les mots de passe MySQL ont été changés après le premier lancement, la base garde
les anciens : `docker compose down -v` puis relancer.

**La page affiche une erreur 500**
`docker compose logs app` montre l'erreur (journal JSON). En dernier recours : tout remettre à zéro (section 4).

**Import Open Library : « Open Library est injoignable » ou délai dépassé**
L'import par ISBN a besoin d'Internet (`openlibrary.org`). Le reste de l'application fonctionne sans. Vérifier la
connexion du poste (proxy d'entreprise, pare-feu) puis réessayer ; dans un lot, les autres ISBN sont quand même
traités et le rapport indique ceux en erreur.

**Une page reste sur l'ancienne version après une mise à jour du code**
Reconstruire l'image : `docker compose up -d --build`.

## 7. Développement sans Docker pour PHP

Pour développer avec `symfony serve` (PHP local), seul MySQL tourne dans Docker :

```powershell
docker compose up -d database
```

Voir la section « Lancer le projet (développement) » du [README](README.md). Attention : `docker compose down -v`
efface aussi la base de développement (c'est le même volume).
