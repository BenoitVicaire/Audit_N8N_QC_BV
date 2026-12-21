# Projet exercice de cours Symfony CDA31-26-01
Ce repository contiendra les corrections des exercices du cours  
Ainsi que les sujets d'exercices dans un dossier `docs/TP_xxxx.md`  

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
