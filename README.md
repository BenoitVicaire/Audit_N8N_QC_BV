# Projet exercice de cours Symfony CDA31-26-01
Ce repository contiendra les corrections des exercices du cours  
Ainsi que les sujets d'exercices dans un dossier `docs/TP_xxxx.md`  

## Installation et lancement du projet

Stack : Symfony 8.1, PHP 8.4+, MySQL 8.4 (dans Docker), Mailpit (Docker, pour les e-mails de test).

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
php -r "echo 'API_STATS_TOKEN=' . bin2hex(random_bytes(32)) . PHP_EOL;" > .env.local
```
Ce fichier contient le jeton Bearer de l'API de statistiques (voir plus bas). Ne le commitez jamais. Si vous changez les identifiants MySQL ou le port, ajoutez aussi `DATABASE_URL="mysql://..."` dans `.env.local`.

### 5. Démarrer la base de données et Mailpit (Docker)
```bash
docker compose up -d --wait
```
La commande télécharge les images au premier lancement et attend que MySQL soit prêt (`healthy`). Les données sont conservées dans le volume `database_data`. Mailpit est accessible sur http://localhost:8025.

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
| `composer db:up` | démarre MySQL et Mailpit (étape 5) |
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
- **Réinitialiser complètement la base** : `docker compose down -v` supprime le volume, puis reprenez à l'étape 5.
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
