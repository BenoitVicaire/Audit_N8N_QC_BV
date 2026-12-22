# Library : projet Symfony CDA31-26-01 + automatisation n8n

Application Symfony de gestion de bibliothèque (catalogue, catégories, utilisateurs), complétée par une API de statistiques et un workflow n8n qui envoie un rapport hebdomadaire par e-mail (audit n8n, scénario A).

Stack : Symfony 8.1, PHP 8.4+, MySQL 8.4, Mailpit (e-mails de test) et n8n 3.6.8, ces trois derniers dans Docker.

Guides : ce fichier (installation et lancement) · [docs/GUIDE_WORKFLOW_N8N.md](docs/GUIDE_WORKFLOW_N8N.md) (créer un workflow).

## 1. Installation

### Prérequis
[Git](https://git-scm.com), [PHP 8.4+](https://www.php.net) (extensions `ctype`, `iconv`, `intl`, `pdo_mysql`), [Composer](https://getcomposer.org), [Symfony CLI](https://symfony.com/download) et [Docker Desktop](https://www.docker.com/products/docker-desktop/) **démarré**.

### Étapes
```bash
git clone https://github.com/BenoitVicaire/Audit_N8N_QC_BV.git Audit_n8n
cd Audit_n8n
composer install
```

Créer le fichier `.env.local` (ignoré par git) avec un jeton aléatoire pour l'API. Cette commande fonctionne dans PowerShell, cmd et bash ; ne la lancez qu'une fois :
```bash
php -r "file_put_contents('.env.local', 'API_STATS_TOKEN=' . bin2hex(random_bytes(32)) . PHP_EOL, FILE_APPEND);"
```
> Sous Windows PowerShell, évitez `> .env.local` : il ajoute une marque d'encodage que Symfony refuse.

Démarrer MySQL, Mailpit et n8n, puis préparer la base :
```bash
docker compose up -d --wait
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console doctrine:fixtures:load --no-interaction
php -d memory_limit=-1 bin/console tailwind:build
```
- Les fixtures **vident la base** avant de la remplir (50 livres, 11 catégories, utilisateurs fictifs) : à ne lancer que sur une base de développement.
- MySQL est publié sur le port **3307** (le 3306 est souvent déjà pris). Si besoin, changez-le dans `compose.override.yaml` et ajoutez `DATABASE_URL` dans `.env.local`.

### Lancer le serveur
```bash
symfony serve -d --no-tls
```
Le site est sur http://127.0.0.1:8000. `--no-tls` (HTTP) est nécessaire pour n8n, qui ne fait pas confiance au certificat HTTPS local. Arrêt : `symfony server:stop`.

| Service | Adresse |
|---|---|
| Application | http://127.0.0.1:8000 |
| n8n | http://localhost:5678 |
| Mailpit (e-mails de test) | http://localhost:8025 |

Raccourcis Composer : `composer setup` (installation, Docker, migrations), `composer dev` (Docker puis serveur), `composer db:fixtures`, `composer db:down` (arrête Docker, données conservées).

### Tests
```bash
php bin/phpunit
```
Faire d'abord l'étape `tailwind:build`. Les tests de l'API n'ont pas besoin du serveur lancé.

## 2. API de statistiques : `GET /api/stats`

Symfony n'avait pas d'API REST, alors que l'audit impose que n8n passe par une API, sans accès SQL. Un endpoint dédié, en lecture seule, renvoie les indicateurs du catalogue. Symfony calcule, n8n orchestre (planification, contrôle, mise en forme, envoi).

```bash
curl -H "Authorization: Bearer <jeton>" "http://127.0.0.1:8000/api/stats?topAuthors=5"
```
`<jeton>` est la valeur de `API_STATS_TOKEN` dans `.env.local`. Réponse :
```json
{
  "generatedAt": "2026-12-21T09:00:00+00:00",
  "totalBooks": 50,
  "totalCategories": 11,
  "booksByCategory": [{ "category": "Science", "total": 12 }],
  "topAuthors": [{ "author": "Stephen King", "total": 8 }]
}
```
| Code | Cas |
|---|---|
| 200 | jeton valide |
| 401 | jeton absent ou invalide (ou `API_STATS_TOKEN` vide : l'API est alors fermée) |
| 404 | `topAuthors` hors de 1 à 50 |
| 405 | méthode autre que GET |

Code : `src/Controller/Api/StatsController.php`, `src/Service/StatisticsService.php`, `src/Security/StatsAccessTokenHandler.php`. Tests : `tests/Controller/Api/StatsControllerTest.php`.

## 3. Mettre en place n8n

Prérequis : la section 1 est terminée et le serveur Symfony tourne avec `--no-tls`.

1. **Vérifier n8n** : `docker compose ps` doit montrer `n8n` en `healthy`.
2. **Créer le compte propriétaire** sur http://localhost:5678. Il est local (volume `n8n_data`), sans lien avec le cloud n8n : une adresse fictive suffit. Ne notez pas le mot de passe dans le dépôt.
3. **Créer les deux credentials** (menu **Credentials → Add credential**). Ils ne sont jamais dans le dépôt ni dans les exports.

   | Nom exact | Type | Valeurs |
   |---|---|---|
   | `Library API Token` | Header Auth | Name : `Authorization` ; Value : `Bearer ` suivi du jeton de `.env.local` |
   | `Mailpit local` | SMTP | Host : `mailer` ; Port : `1025` ; SSL/TLS désactivé ; user et mot de passe : n'importe quoi |

4. **Importer les workflows** du dossier `n8n/`, le workflow d'erreur en premier :
   1. **Create workflow**, puis **⋯ → Import from File** : `n8n/Alerte_erreur_workflows.json`. Choisir le credential `Mailpit local` dans le nœud d'e-mail, puis enregistrer (`Ctrl+S`).
   2. Nouveau workflow, import de `n8n/Rapport_hebdo_stats_Library.json`. Choisir `Library API Token` dans le nœud **HTTP Request** et `Mailpit local` dans les deux nœuds d'e-mail.
   3. Dans le workflow principal : **⋯ → Settings → Error workflow**, choisir `Alerte erreur workflows`, puis enregistrer.
   4. **Activer** le workflow principal (interrupteur en haut à droite).

5. **Tester** : cliquer sur **Execute workflow**. Un e-mail « Rapport hebdomadaire - Library » doit apparaître dans Mailpit.

Fonctionnement : chaque lundi à 13 h (Europe/Paris), le workflow appelle `GET /api/stats`. Si le code est 200 et que `totalBooks` existe, il envoie le rapport HTML ; sinon il envoie une alerte `[ALERTE]`. Si un nœud plante (API éteinte, par exemple), le workflow d'erreur envoie un e-mail `[ERREUR]`. Ce dernier ne réagit qu'aux exécutions **automatiques** d'un workflow actif, pas aux exécutions manuelles.

Dans un nœud n8n, `localhost` désigne le conteneur lui-même : l'API se joint par `http://host.docker.internal:8000/api/stats` et Mailpit par `mailer:1025`.

Pour créer ou modifier un workflow, puis l'exporter proprement dans le dépôt, voir [docs/GUIDE_WORKFLOW_N8N.md](docs/GUIDE_WORKFLOW_N8N.md).

## 4. Dépannage

| Symptôme | Cause et solution |
|---|---|
| `Connection refused` ou `Access denied` côté base | Docker n'est pas démarré ou MySQL n'est pas `healthy` : `docker compose ps`. Vérifier que `.env.local` ne redéfinit pas `DATABASE_URL` vers une autre base. |
| `Found multiple config files` | Un `docker-compose.yml` traîne à côté de `compose.yaml` : seul `compose.yaml` doit exister. |
| n8n ne répond pas | `docker compose ps`, puis `docker compose logs n8n`. |
| `ECONNREFUSED` dans le nœud HTTP Request | Serveur Symfony arrêté, ou URL en `localhost` au lieu de `host.docker.internal`. |
| `307` puis erreur de certificat | Le serveur tourne en HTTPS : le relancer avec `symfony serve -d --no-tls`. |
| `401` dans le nœud HTTP Request | Credential absent, jeton différent de `.env.local`, ou préfixe `Bearer ` oublié. |
| Nœud en erreur juste après l'import | Les credentials ne sont pas dans le fichier : rouvrir le nœud et les choisir. |
| Aucun e-mail `[ERREUR]` | Exécution manuelle, workflow non activé, ou **Settings → Error workflow** non renseigné. |
| Le serveur répond encore après `symfony server:stop` | D'autres `symfony serve` tournent : `netstat -ano \| findstr :8000`, puis `Stop-Process -Id <pid>`. |
| Heure du Schedule Trigger incorrecte | Vérifier **⋯ → Settings → Timezone** du workflow (le service n8n est réglé sur `Europe/Paris`). |

### Données et réinitialisation
- `docker compose down` arrête les conteneurs et **garde** les données.
- `docker compose down -v` supprime **tous** les volumes, y compris `n8n_data` (compte, workflows, credentials) : exportez vos workflows avant.
- Repartir d'une base vide : `docker compose down`, `docker volume ls` pour repérer le volume `…_database_data`, `docker volume rm <nom>`, puis recommencer à `docker compose up -d --wait`.
