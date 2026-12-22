# Créer un workflow n8n : guide rapide
Guide de création d'un workflow de rapport hebdomadaire.

Prérequis : n8n est installé et les deux credentials existent.

## 1. Créer le workflow et son déclencheur
1. Sur http://localhost:5678, **Create workflow**, puis donner un nom en haut à gauche.
2. **Add first step** et choisir un déclencheur :
   - **Manual Trigger** pour tester à la demande ;
   - **Schedule Trigger** pour l'automatiser (par exemple : chaque semaine, lundi, 13 h).

## 2. Appeler l'API
Ajouter un nœud **HTTP Request** après le déclencheur :

| Champ | Valeur |
|---|---|
| Method | `GET` |
| URL | `http://host.docker.internal:8000/api/stats?topAuthors=5` |
| Authentication | Generic Credential Type → Header Auth → `Library API Token` |
| Options → Response | *Include Response Headers and Status* activé |
| Options → Never Error | activé |

*Never Error* évite qu'un `401` fasse planter le nœud : le workflow reçoit le code et peut décider quoi faire. Ne pas utiliser `localhost` : dans le conteneur, il désigne n8n lui-même.

Cliquer sur **Execute step** : l'onglet **Output** doit afficher `statusCode: 200` et la réponse dans `body`.

## 3. Ajouter une condition
Ajouter un nœud **If** : il vérifie le statut de la réponse de l'API et que les données sont exploitables. Ses quatre conditions sont combinées en **AND** :

| Valeur | Type → opération | Pourquoi |
|---|---|---|
| `{{ $json.statusCode }}` | Number → *is equal to* `200` | L'API a répondu sans erreur |
| `{{ $json.body.totalBooks }}` | Number → *exists* | Le corps contient bien les statistiques |
| `{{ $json.body.booksByCategory }}` | Array → *exists* | Champ lu par le nœud HTML |
| `{{ $json.body.topAuthors }}` | Array → *exists* | Champ lu par le nœud HTML |

La sortie **true** continue vers le rapport, la sortie **false** vers l'alerte. Sans les deux dernières conditions, une réponse 200 incomplète passerait le If et ferait planter le nœud HTML : l'équipe recevrait un `[ERREUR]` technique au lieu d'une `[ALERTE]` claire.

## 4. Mettre en forme et envoyer le rapport (branche true)
1. Nœud **HTML**, mode *Generate HTML Template* : écrire le rapport en tableaux HTML. Les expressions lisent la réponse, par exemple `{{ $json.body.totalBooks }}` ou `{{ $json.body.topAuthors.map(a => a.author).join(', ') }}`.
2. Nœud **Send Email** : credential `Mailpit local`, destinataire fictif (`responsable@library.test`), sujet « Rapport hebdomadaire - Library », *Email Format* HTML, contenu `{{ $json.html }}`.

## 5. Envoyer une alerte (branche false)
Nœud **Send Email** relié à la sortie **false** : destinataire `equipe-technique@library.test`, sujet commençant par `[ALERTE]`, texte avec le code reçu : `{{ $json.statusCode }}`.

## 6. Gérer les erreurs
1. Créer un **second workflow** commençant par un nœud **Error Trigger**, suivi d'un **Send Email** (sujet `[ERREUR]`, avec `{{ $json.workflow.name }}`, `{{ $json.execution.lastNodeExecuted }}` et `{{ $json.execution.error.message }}`).
2. Dans le workflow principal : **⋯ → Settings → Error workflow**, choisir ce second workflow, puis enregistrer.

## 7. Tester et activer
| Test | Résultat attendu |
|---|---|
| **Execute workflow** avec l'API en marche | Branche true : e-mail du rapport dans Mailpit (http://localhost:8025) |
| Faux jeton dans le credential | Branche false : e-mail `[ALERTE]` avec le code `401` (remettre le vrai jeton ensuite) |
| Serveur Symfony arrêté, workflow **activé** | Exécution en erreur dans **Executions** ; e-mail `[ERREUR]` |

L'*Error Trigger* ne réagit qu'aux exécutions automatiques : pour tester l'erreur, activez le workflow (interrupteur en haut à droite / publish) et mettez temporairement le Schedule Trigger sur un intervalle d'une minute. Remettez la fréquence hebdomadaire ensuite.

## 8. Exporter dans le dépôt
1. **⋯ → Download**, puis remplacer le fichier dans `n8n/`.
2. Retirer du JSON : `id`, `versionId`, le bloc `meta`, les `webhookId`, `errorWorkflow` dans `settings` ; vider `pinData` et mettre `active` à `false`.
3. Vérifier qu'aucun secret ne reste :
   ```powershell
   Select-String -Path n8n\*.json -Pattern 'Bearer|instanceId|webhookId|versionId'
   ```
   La commande ne doit rien afficher. Les credentials ne sont jamais exportés : seul leur nom apparaît.

## Bonnes pratiques
- Nommer les nœuds clairement (`API Ok ?`, `Alerte API`) plutôt que de garder les noms par défaut.
- Ne jamais écrire un jeton ou un mot de passe dans un nœud : utiliser un credential.
- N'utiliser que des adresses fictives (`@library.test`) et des données de test.
