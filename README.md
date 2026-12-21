# Projet exercice de cours Symfony CDA31-26-01
Ce repository contiendra les corrections des exercices du cours  
Ainsi que les sujets d'exercices dans un dossier `docs/TP_xxxx.md`  

## Installation et lancement du projet

Stack : Symfony 8.1, PHP 8.4+, MySQL 8.4 (dans Docker), Mailpit (Docker, pour les e-mails de test), n8n 3.6.8 (Docker, voir [Automatisation n8n](#automatisation-n8n-scénario-a)).

### 1. Prérequis
Installés sur le poste : [Git](https://git-scm.com), [PHP 8.4+](https://www.php.net) (extensions `ctype`, `iconv`, `intl`, `pdo_mysql`), [Composer](https://getcomposer.org), le [Symfony CLI](https://symfony.com/download) et [Docker Desktop](https://www.docker.com/products/docker-desktop/) **démarré**.

### 2. Cloner le dépôt
```bash
git clone <url-du-depot> Audit_n8n
cd Audit_n8n
```

### 3. Installer les dépendances PHP
```bash
composer install
```

### 4. Configurer l'environnement local
Le fichier `.env` (versionné) contient les valeurs par défaut, déjà alignées sur le `compose.yaml` : base `app`, utilisateur `app`, mot de passe `app`, port **3307** de la machine. Les valeurs propres à chaque poste, et surtout les secrets, vont dans `.env.local`, qui est ignoré par git :
```bash
php -r "file_put_contents('.env.local', 'API_STATS_TOKEN=' . bin2hex(random_bytes(32)) . PHP_EOL, FILE_APPEND);"
```
La commande fonctionne à l'identique dans PowerShell, l'invite de commandes Windows et bash : c'est PHP qui écrit le fichier. Elle **ajoute** une ligne à `.env.local` sans effacer son contenu ; ne la lancez qu'une fois. N'utilisez pas de redirection `> .env.local` sous Windows PowerShell : elle ajoute en tête de fichier une marque d'encodage (BOM) que Symfony refuse (`Invalid character in variable name`).

Ce fichier contient le jeton Bearer de l'API de statistiques (voir plus bas). Ne le commitez jamais. Si vous changez les identifiants MySQL ou le port, ajoutez aussi `DATABASE_URL="mysql://..."` dans `.env.local`.

### 5. Démarrer la base de données, Mailpit et n8n (Docker)
```bash
docker compose up -d --wait
```
La commande télécharge les images au premier lancement et attend que les conteneurs soient prêts (`healthy`). Les données sont conservées dans les volumes `database_data` (MySQL) et `n8n_data` (n8n). Mailpit est accessible sur http://localhost:8025, n8n sur http://localhost:5678 (sa première configuration est décrite dans [Automatisation n8n](#automatisation-n8n-scénario-a)).

> Le port **3307** est utilisé volontairement : un MySQL local occupe souvent déjà le 3306. Si le 3307 est pris à son tour, changez-le dans `compose.override.yaml` et dans `DATABASE_URL`.

### 6. Créer le schéma (migrations)
```bash
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:migrations:migrate --no-interaction
```

### 7. Charger les données de test (fixtures)
```bash
php bin/console doctrine:fixtures:load --no-interaction
```
Attention : cette commande **vide la base** avant de la remplir (50 livres, 11 catégories, des utilisateurs fictifs). À ne lancer que sur une base de développement.

### 8. Construire le CSS (Tailwind)
```bash
php -d memory_limit=-1 bin/console tailwind:build
```
Le `-d memory_limit=-1` évite une erreur de mémoire au téléchargement du binaire Tailwind lors de la première exécution. Cette étape est nécessaire pour que les pages (et certains tests) s'affichent.

### 9. Lancer le serveur
```bash
symfony serve -d
```
L'adresse est affichée dans le terminal (en général https://127.0.0.1:8000). Pour l'arrêter : `symfony server:stop`.

### Raccourcis Composer
| Commande | Effet |
|---|---|
| `composer db:up` | démarre MySQL, Mailpit et n8n (étape 5) |
| `composer db:fixtures` | recharge les fixtures (étape 7) |
| `composer setup` | `composer install`, Docker, création de la base et migrations (étapes 3, 5, 6) |
| `composer dev` | démarre Docker puis `symfony serve` |
| `composer db:down` | arrête les conteneurs (les données sont gardées) |

### Tests
```bash
php bin/phpunit
```
Pensez à avoir fait l'étape 8 avant. Un test d'origine, `BookDeletionTest::testBookDetailRendersAndSubmitsTheDeletionForm`, échoue encore et n'est pas lié à l'API.

### Dépannage
- **`Connection refused` ou `Access denied`** : Docker n'est pas démarré, ou le conteneur n'est pas `healthy` (`docker compose ps`). Vérifiez aussi que `.env.local` ne redéfinit pas `DATABASE_URL` avec une autre base.
- **Réinitialiser uniquement la base** : `docker compose down` puis `docker volume rm audit_n8n_qc_bv_database_data`, et reprenez à l'étape 5. Évitez `docker compose down -v` : il supprime **tous** les volumes, y compris celui de n8n (workflows, credentials, compte propriétaire).
- **`Found multiple config files` au lancement de Docker** : un fichier `docker-compose.yml` traîne à côté de `compose.yaml`. Seul `compose.yaml` est utilisé et c'est le seul à garder.

## API de statistiques du catalogue (`GET /api/stats`)

### Pourquoi cette API ?
Le projet est une application Symfony rendue côté serveur (Twig, EasyAdmin) : elle n'expose aucune API REST. Or l'audit n8n (scénario A, rapport statistique hebdomadaire) impose que n8n interagisse avec la Library **via l'API, sans accès SQL direct** à la base. Il fallait donc créer le point d'entrée manquant. Le calcul reste dans Symfony (qui connaît le modèle de données et le `StatisticsService`), et n8n se limite à l'orchestration : planification, vérification de la réponse, mise en forme et envoi du rapport. Un seul endpoint dédié a été préféré à API Platform, jugé disproportionné pour un besoin de lecture unique.

### Ce qu'elle fait
`GET /api/stats?topAuthors=5` renvoie en JSON : la date de génération, le nombre de livres, le nombre de catégories, la répartition des livres par catégorie et les auteurs les plus représentés (1 à 50, 5 par défaut).

```json
{
  "generatedAt": "2026-12-21T09:00:00+00:00",
  "totalBooks": 42,
  "totalCategories": 8,
  "booksByCategory": [{ "category": "Science", "total": 12 }],
  "topAuthors": [{ "author": "Yuval Noah Harari", "total": 5 }]
}
```

- **Lecture seule** : seule la méthode `GET` est acceptée.
- **Périmètre minimal** : aucune donnée sur les utilisateurs ni les réservations n'est exposée.
- **Authentification** : jeton Bearer (`Authorization: Bearer <jeton>`) sur un pare-feu `api` sans session. Le jeton est lu dans la variable d'environnement `API_STATS_TOKEN` et comparé en temps constant. Une variable vide ferme l'API. Réponses : `200`, `401` (jeton absent ou invalide), `404` (`topAuthors` invalide), `405` (autre méthode).

### Configuration
Définir un jeton long et aléatoire dans `.env.local` (jamais dans `.env`, qui est versionné) :

```dotenv
API_STATS_TOKEN=<jeton-aleatoire>
```

Test manuel : `curl -H "Authorization: Bearer <jeton>" http://localhost:8000/api/stats`

### À quoi elle servira
- Elle est la source de données du workflow n8n du scénario A : un déclencheur planifié appelle l'endpoint avec le jeton enregistré dans les *credentials* n8n, une condition vérifie la réponse (statut et structure), puis le rapport est généré et envoyé.
- Elle sert de contrat d'échange documenté pour le dossier d'audit (conception, plan de test, sécurité).
- Elle est un point d'audit en soi : gestion du secret, exposition, comportement en cas d'erreur ou d'indisponibilité.

Code : `src/Controller/Api/StatsController.php`, `src/Service/StatisticsService.php` (`getCatalogStats`), `src/Security/StatsAccessTokenHandler.php`. Tests : `tests/Controller/Api/StatsControllerTest.php`.

## Automatisation n8n (scénario A)

n8n tourne en local dans Docker, déclaré comme service `n8n` dans `compose.yaml`. Aucun compte n8n.io (cloud) n'est nécessaire.

### Configuration du service
| Élément | Valeur | Pourquoi |
|---|---|---|
| Image | `docker.n8n.io/n8nio/n8n:3.6.8` | Version épinglée : tout le monde installe la même (reproductibilité). |
| Port | `127.0.0.1:5678` | Interface accessible depuis le poste uniquement, pas depuis le réseau local. |
| `GENERIC_TIMEZONE` / `TZ` | `Europe/Paris` | Fuseau du *Schedule Trigger* (par défaut `America/New_York`). |
| `N8N_DIAGNOSTICS_ENABLED` | `false` | Pas de télémétrie envoyée à l'éditeur. |
| `extra_hosts` | `host.docker.internal:host-gateway` | Permet au conteneur de joindre l'application Symfony lancée sur le poste. |
| Volume | `n8n_data` → `/home/node/.n8n` | Conserve la base SQLite de n8n (workflows, historique), les credentials et **la clé qui les chiffre**. |

### 1. Démarrer n8n
Prérequis : avoir suivi les étapes 1 à 9 ci-dessus (l'API doit tourner pour que le workflow fonctionne).
```bash
docker compose up -d --wait
```
Pour démarrer n8n seul : `docker compose up -d --wait n8n`.

> Si un fichier `docker-compose.yml` est encore présent dans le dépôt, indiquez les fichiers explicitement : `docker compose -f compose.yaml -f compose.override.yaml up -d --wait`.

### 2. Vérifier l'installation
| Vérification | Commande | Résultat attendu |
|---|---|---|
| État du conteneur | `docker compose ps` | `n8n` en état `healthy` |
| Santé de n8n | ouvrir http://localhost:5678/healthz | `{"status":"ok"}` |
| Version | `docker compose logs n8n` | `Version: 3.6.8` puis `Editor is now accessible via: http://localhost:5678` |
| Fuseau horaire | `docker compose exec n8n date` | heure de Paris (`CET` / `CEST`) |
| Accès à l'API depuis n8n | `docker compose exec n8n wget -S -O /dev/null http://host.docker.internal:8000/api/stats` | `401 Unauthorized` (normal : pas de jeton). `Connection refused` = le serveur Symfony n'est pas lancé. |

### 3. Créer le compte propriétaire (premier lancement)
Ouvrir http://localhost:5678. n8n demande de créer un compte **propriétaire local** : il est stocké uniquement dans le volume `n8n_data`, sans lien avec le cloud n8n. Une adresse fictive suffit ; choisissez un mot de passe solide et ne le notez pas dans le dépôt. La proposition de clé de licence gratuite (« Community edition enregistrée ») est facultative.

### 4. Créer les credentials
Les identifiants se saisissent dans n8n (**Credentials → Add credential**), jamais dans les nœuds ni dans le dépôt. Ils sont chiffrés dans le volume et **ne sont pas inclus** dans l'export JSON d'un workflow.

**API de statistiques** — type *Header Auth* :
| Champ | Valeur |
|---|---|
| Name | `Authorization` |
| Value | `Bearer ` suivi du jeton `API_STATS_TOKEN` de votre `.env.local` |

**Envoi des e-mails (Mailpit)** — type *SMTP* :
| Champ | Valeur |
|---|---|
| Host | `mailer` (nom du service Docker de Mailpit) |
| Port | `1025` |
| SSL/TLS | désactivé |
| User / Password | n'importe quelle valeur (Mailpit accepte tout) |

Le bouton de test du credential SMTP doit réussir. Les e-mails envoyés par n8n s'affichent sur http://localhost:8025.

### 5. Adresses à utiliser depuis n8n
À l'intérieur du conteneur, `localhost` désigne le conteneur lui-même, pas le poste.

| Service | Depuis votre navigateur | Depuis un nœud n8n |
|---|---|---|
| API Symfony | http://127.0.0.1:8000/api/stats | `http://host.docker.internal:8000/api/stats` |
| Mailpit (SMTP) | — | `mailer:1025` |
| Mailpit (interface) | http://localhost:8025 | — |

> Si `symfony serve` tourne en **HTTPS** (certificat local installé avec `symfony server:ca:install`), n8n ne fait pas confiance à ce certificat : appelez l'API en `http://`, ou lancez le serveur avec `symfony serve -d --no-tls`.

### 6. Importer ou exporter le workflow
- **Importer** : dans n8n, créer un workflow vide, puis menu **⋯ → Import from File** et choisir le fichier JSON. Associer ensuite les credentials créés à l'étape 4 aux nœuds qui les utilisent (ils ne voyagent pas avec le fichier).
- **Exporter** : menu **⋯ → Download**. Avant de committer le fichier, vérifier qu'il ne contient ni jeton, ni mot de passe, ni donnée personnelle.

### 7. Données, sauvegarde et réinitialisation
- `docker compose down` arrête les conteneurs **et garde** les workflows.
- `docker compose down -v` **supprime** le volume `n8n_data` : compte propriétaire, workflows, credentials et historique sont perdus. Exportez vos workflows avant.
- Repartir de zéro pour n8n uniquement (pour s'entraîner à la procédure) :
  ```bash
  docker compose rm -sf n8n
  docker volume rm audit_n8n_qc_bv_n8n_data
  docker compose up -d --wait n8n
  ```

### Dépannage n8n
- **http://localhost:5678 ne répond pas** : `docker compose ps` puis `docker compose logs n8n`.
- **Le workflow ne joint pas l'API** (`ECONNREFUSED`) : le serveur Symfony n'est pas lancé (`symfony serve -d`), ou l'URL utilise `localhost` au lieu de `host.docker.internal`.
- **`401` dans le nœud HTTP Request** : credential absent, jeton différent de celui du `.env.local`, ou valeur sans le préfixe `Bearer `.
- **Le Schedule Trigger se déclenche à la mauvaise heure** : vérifier `GENERIC_TIMEZONE` et le fuseau dans les paramètres du workflow (**⋯ → Settings → Timezone**).
- **L'*Error Trigger* ne se déclenche pas** : il ne réagit qu'aux exécutions **automatiques** ; le workflow doit être publié, une exécution manuelle ne le déclenche pas.
