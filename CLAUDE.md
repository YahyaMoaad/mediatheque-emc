# CLAUDE.md — PFE Challenge EMC : Gestion d'un réseau de médiathèques

## Contexte
Projet de challenge PFE (Education Media Company). Sujet 4 : gestion d'un réseau de deux médiathèques
(~8 000 documents : livres, BD, DVD ; ~1 500 adhérents).
L'énoncé complet est dans `docs/brief/` : lis `00-demarche.md` et `sujet-4-mediatheque.md` avant toute tâche importante.
**Date limite : mercredi 2 décembre 2026, 22h00 (heure du Maroc).** Priorité : 3 niveaux solides plutôt que 5 bâclés.

## Stack imposée
- Symfony 7.4, PHP 8.2+ (local : PHP 8.6 sous Windows via Scoop), MySQL 8, Doctrine ORM + migrations.
- Front : Twig + Stimulus/Turbo (AssetMapper, pas de Node). EasyAdmin autorisé pour le back-office.
- Tests : PHPUnit (`php bin/phpunit`), base de test MySQL dédiée.
- Fixtures : DoctrineFixturesBundle (+ Faker en `fr_FR`), données réalistes.
- MySQL tourne dans Docker (`docker compose up -d`) ; l'app tourne en local avec `symfony serve` pendant le dev.
- Environnement : Windows + PowerShell. Écris les commandes pour PowerShell.

## Niveaux (cumulatifs)
1. Modéliser : entités, migrations, fixtures, back-office.
2. Règles : quotas/durées de prêt selon la formule, file de réservation (FIFO), prolongation seulement si personne n'attend,
   pénalités de retard, exemplaires perdus/abîmés, transferts entre sites, transactions + verrous, tests.
3. Produit : rôles adhérent/bibliothécaire/admin, catalogue public avec recherche, espace adhérent, statistiques.
4. API Open Library : création de fiche depuis un ISBN (unité et lot).
5. Docker complet (`docker compose up`) + `INSTALL.md`.

## Règles Git (évaluées : 15 points, historique obligatoire)
- Commits petits et fréquents, un sujet par commit, message explicite en style Conventional Commits
  (`feat:`, `fix:`, `test:`, `docs:`, `chore:`, `refactor:`).
- Tout commit dont le code vient de toi se termine par le trailer :
  `Co-authored-by: Claude <noreply@anthropic.com>`
- JAMAIS de `git rebase`, `git push --force`, `git commit --amend` sur un commit déjà poussé, ni de squash.
- Lance les tests avant chaque commit qui touche au code métier. Ne commite pas de code qui casse les tests.
- Ne pousse pas (`git push`) sans que je le demande ; propose-le en fin de tâche.

## Façon de travailler
- Avant de coder une fonctionnalité non triviale : propose un plan court et attends ma validation.
- Le modèle de données (`docs/MODELE.md`, diagramme Mermaid) est validé par moi avant de générer les entités.
- Chaque hypothèse ou décision va dans `docs/DECISIONS.md`, datée (AAAA-MM-JJ), avec sa justification.
  Les réponses aux « Questions à trancher » du sujet y figurent.
- Règles métier dans des services dédiés (`src/Service/...`), pas dans les contrôleurs.
- Concurrence : transactions Doctrine + verrous (pessimistes ou optimistes) là où deux requêtes peuvent se télescoper.
- Documentation et textes de l'interface en français. Code (classes, variables) en anglais.

## Sécurité
- Aucun secret dans le dépôt. Les variables vont dans `.env.example` (valeurs factices) ; les vraies dans `.env.local`.
- Pas de données personnelles réelles dans les fixtures.

## Livrables à maintenir à jour
`README.md` (sujet, niveaux atteints, ce qui marche, ce qui reste, lancement), `docs/MODELE.md`, `docs/DECISIONS.md`,
`tests/`, `.env.example`, `INSTALL.md` (niveau 5).
