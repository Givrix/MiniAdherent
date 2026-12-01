# Gestion autonome des adhérents d'une association.

## Fonctionnalités

- Saisie simplifiée d'un adhérent : personne physique ou morale (prénom, nom, pseudo, société, email) et date d'adhésion.
  Contraintes : ((prénom + nom) ou un pseudo) pour un physique, raison sociale pour un moral (prénom et nom restent
  affichés et optionnels pour un moral) ; l'email est optionnel.
  La date de création du membre en base est alignée sur la date d'adhésion saisie lors de la création.
- Deux modes de fin d'adhésion, paramétrables par le gestionnaire (page Paramètres) :
  - **date flottante** (défaut) : date d'adhésion + 1 an, réadhésion reportée depuis la période en cours ;
  - **période fixe annuelle** : deux dates paramétrables (format JJ/MM, défauts 31/07 et 01/06) —
    adhésion **avant** la date de bascule → fin de période de l'année en cours ;
    adhésion **à partir** de la date de bascule → fin de période de l'année suivante.
- Import / export CSV des membres (upsert par email, séparateur auto-détecté, UTF-8, dates AAAA-MM-JJ).
  Colonnes de dates : `created_at` (date de création) et `subscription_end` (fin d'adhésion) ; la date d'adhésion n'est pas saisie, elle est déduite de la fin d'adhésion moins un an (à défaut, la date de création sert de date d'adhésion).
- **Auto-inscription publique** : sans session active, la page d'accueil devient un formulaire d'inscription (pas de date d'adhésion — les dates restent nulles ; recherche disponible comme en mode connecté, mais aucune édition ni suppression). Les fiches renvoyées aux visiteurs non connectés sont censurées (prénom, nom, pseudo, société et email masqués, ex. `J**n D****T`, `j**n@e*****e.org`) ; l'accès aux endpoints publics est limité en débit (throttle).
- Recherche en direct « foolproof » des adhérents au fil de la saisie pour éviter les doublons : chaque terme tapé dans prénom, nom ou pseudo est cherché dans les champs d'identité (prénom, nom, pseudo, société), insensible à la casse et aux accents (empreinte de recherche normalisée stockée en base), ce qui rend la recherche tolérante à une inversion nom/prénom, à un pseudo saisi dans un champ de nom, à un ordre de mots inversé (« Dupont Jean ») ou à des accents omis (« peres » trouve « Pérès »), et rattrape les fautes d'orthographe phonétiquement proches grâce à une empreinte phonétique (soundex français) : « dupond » trouve « Dupont », « martins » trouve « Martin », « peres » trouve un « Perrez » mal orthographié ; champs tous vides (mode connecté), la recherche liste les fiches sans date d'adhésion encore à compléter. La liste se rafraîchit automatiquement toutes les 30 s en mode connecté : une nouvelle auto-inscription apparaît sans recharger la page.
- Blocage des doublons à la création comme à l'édition : pseudo identique refusé quand l'identité repose sur le pseudo seul (prénom et nom vides), email identique refusé (comparaison insensible à la casse). Un tip ambre « Membre déjà existant » s'affiche sous les champs concernés au fil de la saisie.
- Fiche adhérent, édition et suppression.
- **Synchronisation newsletter MailPoet** (optionnelle) : à chaque nouvelle adhésion ou modification d'une adresse
  email, l'adresse est inscrite à la liste unique du site WordPress (voir « Synchronisation MailPoet » ci-dessous).
- Aucune gestion de montant ni de paiement : les cotisations sont saisies directement dans Dolibarr.

## Stack

- Laravel 13 (PHP >= 8.3) — backend, base de données, authentification par session.
- Vite + Vue 3 + Tailwind CSS 4 — frontend.
- SQLite par défaut (fichier `database/database.sqlite`), migration vers MySQL possible via `.env`.

## Démarrage rapide

```sh
# 1. Dépendances PHP et JS
composer install
npm install

# 2. Configuration
cp .env.example .env
php artisan key:generate

# 3. Base de données
touch database/database.sqlite
php artisan migrate --seed

# 4. Build des assets front (obligatoire avant le premier lancement)
npm run build

# 5. Lancement
php artisan serve   # http://localhost:8000
```

Le compte de gestionnaire est créé par le seeder à partir des variables
`ADMIN_EMAIL` / `ADMIN_PASSWORD` (voir `.env.example`) — à personnaliser avant
la première exécution, sinon les identifiants par défaut sont
`admin@exemple.org` / `M1niAdherent!` (à changer impérativement).

Après toute modification de ces variables, réexécutez le seeder — il garantit
que seuls les comptes définis dans le `.env` existent :

```sh
php artisan db:seed --force
```

### Rôles

- **Administrateur** (`ADMIN_EMAIL` / `ADMIN_PASSWORD`) : toutes les fonctionnalités, y compris la page
  Paramètres (mode de calcul, import/export CSV).
- **Éditeur** (`EDITOR_EMAIL` / `EDITOR_PASSWORD`, optionnel) : gestion des adhérents (saisie, édition,
  suppression, autoinscription) **sans** accès aux Paramètres. Laisser vide pour n'avoir que l'administrateur.

## Développement

```sh
npm run dev        # build Vite en mode watch (bundleling à chaud, remplace npm run build)
php artisan serve  # http://localhost:8000
```

`npm run dev` doit rester actif pendant le développement : sans lui et sans build
préalable, les pages renvoient l'exception `ViteManifestNotFoundException`.

## Paramètres et CSV

La page **Paramètres** (lien en haut à droite, réservée à la session connectée) permet de basculer entre
les deux modes de calcul et d'importer/exporter les membres :
- export : `GET /members/export` (colonnes `morphy;firstname;lastname;pseudo;company;email;created_at;subscription_end`) ;
- import : `POST /members/import` (mêmes colonnes ; connexion par email → mise à jour si existant, sinon création ;
  la date d'adhésion est extrapolée par déduction d'un an depuis la fin d'adhésion ; si la fin est absente, la date
  de création sert de date d'adhésion et la fin est recalculée selon le mode courant ; les lignes en erreur sont
  signalées sans bloquer le reste).

Le changement de mode s'applique aux adhésions saisies après la bascule ; les dates déjà enregistrées ne sont pas recalculées.

## Synchronisation MailPoet

L'API officielle de MailPoet est une API PHP qui ne fonctionne qu'à l'intérieur de WordPress : un dépôt fournit donc
deux éléments qui se complètent.

### 1. Passerelle côté WordPress (`wordpress/mu-plugins/miniadherent-mailpoet-bridge.php`)

Un petit mu-plugin expose les méthodes officielles `getLists` et `addSubscriber` via une route REST sécurisée par clé :

1. Copier le fichier dans `wp-content/mu-plugins/` sur le site WordPress où MailPoet est actif.
2. Remplacer la clé par défaut (`MINIADHERENT_MAILPOET_KEY`) par une valeur longue et aléatoire — directement dans le
   fichier ou via `define(...)` dans `wp-config.php`.
3. La passerelle expose `GET /wp-json/miniadherent/v1/lists` et `POST /wp-json/miniadherent/v1/subscribers`
   (en-tête `X-MA-Key`). L'inscription utilise les options `send_confirmation_email = true` et
   `schedule_welcome_email = true` : le double opt-in des réglages MailPoet est respecté.

### 2. Application MiniAdherent

Dans `.env`, renseigner :

```env
MAILPOET_BRIDGE_URL=https://mon-site-wordpress.example   # sans /wp-json
MAILPOET_BRIDGE_KEY=<la clé définie dans le mu-plugin>
```

Sans ces variables (ou avec une valeur vide), la synchronisation est désactivée — l'application reste 100 % autonome.

Comportement :
- déclenchée à chaque **création d'adhérent** et à chaque **modification d'adresse email** (pas à l'import CSV) ;
- si l'adhérent n'a que pseudo et email, le pseudo sert de Prénom et le Nom reste vide ;
- l'inscription à la liste se fait sur la **seule liste en place**, référencée par `getLists` ;
- un adhérent déjà inscrit (erreur MailPoet n° 12) est simplement ignoré.

La synchronisation passe par une **file de tâches** (`App\Jobs\SyncMailPoetSubscriber`) : si le WordPress est
indisponible, les requêtes non abouties restent en attente et sont retentées automatiquement (5 tentatives,
backoff 1 min / 5 min / 30 min / 2 h), puis rejoint la table `failed_jobs` en dernier recours. Les erreurs
« déjà inscrit » (code 12) ne sont jamais retentées. La file s'appuie sur `QUEUE_CONNECTION=database` : un
worker doit être actif en production :

```sh
php artisan queue:work   # ou un service supervisor/systemd dédié
```

Pour rejouer la synchronisation de tous les adhérents disposant d'une adresse email (par exemple après une
indisponibilité prolongée du WordPress, ou un correctif sur la passerelle) :

```sh
php artisan mailpoet:sync
```

La commande est idempotente : les adresses déjà inscrites dans MailPoet (code 12) sont ignorées.

## Dépannage

**`ViteManifestNotFoundException` (manifest.json introuvable)** : les assets front
ne sont pas compilés. Lancez `npm run build` (production) ou gardez
`npm run dev` actif (développement), puis rechargez la page.

## Production

```sh
composer install --no-dev --optimize-autoloader
npm run build
php artisan config:cache route:cache view:cache
```

## Roadmap Dolibarr

L'application est volontairement autonome : les données adhérents vivent dans
sa propre base. Une future version pourra exporter ou synchroniser les
adhérents vers l'API REST de Dolibarr (modules Adhérents/Tiers), avec un suivi
d'état par adhérent pour absorber les indisponibilités de l'API.
