# TP — Construire un tableau de bord statistique avec EasyAdmin

**Formation :** Concepteur développeur d'applications (CDA) — Bac+3/4  
**Module :** Symfony — Doctrine ORM et EasyAdmin  
**Durée indicative :** 3 heures (hors approfondissements)  
**Modalité :** réalisation individuelle, recherches documentaires autorisées  
**Projet support :** [Book Library — symfony-cda31-26-01](https://github.com/mithridatem/symfony-cda31-26-01)

---

## 1. Contexte et objectif

Dans le TP précédent, vous avez étendu EasyAdmin en créant une action et une page personnalisées pour modifier le mot de passe d'un utilisateur.

Le gestionnaire de Book Library souhaite désormais disposer d'une vue d'ensemble des données de sa bibliothèque. Actuellement, la page d'accueil de l'administration redirige vers le CRUD des catégories. Vous devez remplacer cette redirection par un **tableau de bord statistique alimenté par les données réelles de la base**.

L'objectif principal n'est pas de produire une interface graphique complexe, mais de construire des **requêtes d'agrégation efficaces, de restituer des indicateurs exacts et de justifier vos choix techniques**.

### Compétences mobilisées

- Construire des requêtes personnalisées avec le QueryBuilder de Doctrine ORM.
- Exploiter `COUNT`, `DISTINCT`, `INNER JOIN`, `LEFT JOIN`, `GROUP BY` et `ORDER BY`.
- Distinguer une entité hydratée d'un résultat scalaire.
- Centraliser les calculs et l'orchestration dans un service et restituer les données via un DTO.
- Intégrer une page personnalisée dans EasyAdmin et afficher des données avec Twig.
- Vérifier l'exactitude des résultats et mesurer l'impact de deux stratégies de récupération des données.

### Prérequis

- Projet Symfony fonctionnel avec Doctrine et EasyAdmin (Symfony 8.1, EasyAdmin 5.x sur le projet support).
- Accès à l'administration avec un compte `ROLE_ADMIN`.
- Base locale contenant des livres, des catégories, des utilisateurs et des associations entre ces entités.
- Notions de SQL, POO, repositories, services, DTO et Twig.

## 2. Préparer votre environnement — 10 min

Deux points de départ sont possibles :

### Option A — Repartir de votre propre réalisation

Si votre TP précédent fonctionne, conservez vos modifications. Vérifiez l'état Git, enregistrez votre travail sur votre branche actuelle si nécessaire, puis créez une nouvelle branche :

```bash
git status
git switch -c feat/admin-dashboard-stats
```

### Option B — Repartir de la correction du formateur

La correction du TP précédent est destinée à être intégrée à `main` via la PR issue de `feat/admin-change-password`. **Après confirmation de sa fusion par le formateur**, partez d'une copie à jour de `main`.

Si vous avez des modifications non enregistrées, sauvegardez-les sur votre branche avant de changer de branche. N'écrasez pas votre travail.

```bash
git status
git switch main
git pull --ff-only origin main
git switch -c feat/admin-dashboard-stats
```

Si vous n'avez pas encore cloné le projet, clonez le dépôt puis appliquez cette procédure. Si la PR n'est pas encore fusionnée, attendez la consigne du formateur ou utilisez votre propre réalisation (option A).

### Vérifications communes

```bash
composer install
php bin/console debug:router
php bin/console doctrine:schema:validate
```

Vérifiez votre configuration locale de base de données (`.env.local`), démarrez le serveur habituel et connectez-vous à `/admin`. Si votre base doit être initialisée, suivez le README du projet et les consignes du formateur. Ne chargez pas de fixtures destructives dans une base contenant des données à conserver.

- [ ] L'administration est accessible et les CRUD fonctionnent.
- [ ] La fonctionnalité du TP précédent reste disponible.
- [ ] Vous travaillez sur votre nouvelle branche.

---

## 3. Étape 1 — Analyser le besoin et les relations — 15 min

### 3.1. Indicateurs obligatoires

| Indicateur | Définition attendue |
| --- | --- |
| Nombre total de livres | Nombre d'entités `Book` distinctes. |
| Nombre de livres réservés | Livres associés à au moins un utilisateur. |
| Nombre de livres non réservés | Livres associés à aucun utilisateur. |
| Nombre total de réservations | Nombre d'associations livre-utilisateur. |
| Nombre d'utilisateurs inscrits | Tous les comptes `User`, administrateurs compris. |
| Nombre de catégories | Toutes les entités `Category`, même les catégories vides. |
| Taux de livres réservés | Livres réservés / nombre total de livres × 100. |
| Livres par catégorie | Nombre de livres pour chaque catégorie non vide. |
| Top 5 des livres réservés | Les cinq livres ayant le plus d'utilisateurs associés (uniquement les livres réservés). |

**Convention métier du TP :** une association `Book.users` représente une réservation. Le modèle actuel ne comporte ni entité de réservation indépendante, ni date ou statut de réservation. Il ne permet donc pas de calculer un historique des emprunts ou de déterminer une disponibilité physique. Les indicateurs portent sur les associations actuellement enregistrées.

### 3.2. Examiner le code existant

Ouvrez `src/Entity/Book.php`, `Category.php`, `User.php` et `src/Repository/BookRepository.php`.

Identifiez les deux collections `ManyToMany` de `Book`. Vérifiez notamment si `Category` possède une relation inverse vers `Book`.

```mermaid
erDiagram
    BOOK }o--o{ USER : "reservations"
    BOOK }o--o{ CATEGORY : "classification"
```

Questions avant de coder :

1. Un livre réservé par trois utilisateurs représente combien de livres réservés ? Combien de réservations ?
2. La somme des livres par catégorie doit-elle être égale au total des livres ? Pourquoi ?
3. Que doit afficher le taux de réservation si aucun livre n'existe ?

> Point de contrôle : soyez capables de définir chaque indicateur indépendamment de la manière de l'afficher.

## 4. Étape 2 — Mettre en place la page EasyAdmin — 20 min

### 4.1. Créer le template

Créez `templates/admin/dashboard.html.twig` :

```twig
{% extends '@EasyAdmin/page/content.html.twig' %}

{% block content_title %}
    Statistiques de la bibliothèque
{% endblock %}

{% block main %}
    <p>Bienvenue sur le tableau de bord de Book Library.</p>
{% endblock %}
```

### 4.2. Adapter le DashboardController

Dans `src/Controller/Admin/DashboardController.php`, remplacez uniquement le comportement de la méthode `index()` :

```php
public function index(): Response
{
    return $this->render('admin/dashboard.html.twig');
}
```

Conservez l'attribut `#[AdminDashboard(...)]`, la configuration du titre et les entrées de menu existantes. Si `AdminUrlGenerator` n'est plus utilisé dans votre classe, vous pourrez retirer cette dépendance et son import.

Ne créez ni un nouveau dashboard ni une route Symfony supplémentaire : la route `/admin` existe déjà. Vous pourrez conserver le lien `MenuItem::linkToDashboard(...)`.

### 4.3. Vérifier

- Accédez à `/admin` et vérifiez que le contenu personnalisé s'affiche.
- Naviguez vers un CRUD puis revenez sur le Dashboard via le menu.
- Vérifiez que le menu latéral et le layout EasyAdmin sont conservés.
- Vérifiez que les autres actions, dont celle du TP précédent, fonctionnent toujours.

En cas de doute sur le routage, utilisez `php bin/console debug:router admin` et consultez la documentation EasyAdmin sur les dashboards.

> Point de contrôle : votre page personnalisée s'affiche, même si elle ne contient encore aucune statistique.

---

## 5. Étape 3 — Construire les requêtes d'agrégation — 50 min

Toutes les requêtes doivent être construites dans les repositories, **pas dans le Controller ni dans Twig**. Dans cette étape, vous réaliserez volontairement des méthodes QueryBuilder explicites, même lorsque Doctrine propose déjà `count([])`.

### 5.1. Premier indicateur : nombre total de livres (exemple guidé)

Dans `BookRepository`, ajoutez :

```php
public function countBooks(): int
{
    return (int) $this->createQueryBuilder('b')
        ->select('COUNT(b.id)')
        ->getQuery()
        ->getSingleScalarResult();
}
```

`select()` remplace la sélection par défaut du QueryBuilder. La requête ne sélectionne donc plus des entités `Book`, mais une valeur calculée par la base de données.

Recherchez le rôle de `getSingleScalarResult()` et expliquez pourquoi le cast en `int` est utilisé.

**À réaliser en autonomie :** implémentez sur le même principe `UserRepository::countUsers()` et `CategoryRepository::countCategories()`. Ne chargez pas les entités pour les compter.

### 5.2. Livres réservés et nombre de réservations (partie guidée)

Considérons ce jeu de données simplifié :

| Livre | Utilisateurs associés |
| --- | --- |
| Dune | U1, U2, U3 |
| Fondation | U1 |
| Le Hobbit | Aucun |
| 1984 | Aucun |

Après une jointure interne entre `Book` et `User`, le résultat contient les associations suivantes :

| b.id (illustratif) | u.id (illustratif) |
| --- | --- |
| 1 | 1 |
| 1 | 2 |
| 1 | 3 |
| 2 | 1 |

La jointure multiplie donc les lignes correspondant à certains livres.

Dans `BookRepository`, complétez la sélection de cette méthode :

```php
public function countReservedBooks(): int
{
    return (int) $this->createQueryBuilder('b')
        ->select('...') // TODO : compter les livres distincts
        ->innerJoin('b.users', 'u')
        ->getQuery()
        ->getSingleScalarResult();
}
```

Indice : utilisez `COUNT(DISTINCT b.id)` pour ne compter qu'une fois chaque livre.

**À réaliser :** créez `countReservations(): int` pour compter toutes les associations. Comparez le résultat avec la méthode précédente. Sur le jeu ci-dessus, vous devez obtenir **2 livres réservés et 4 réservations**.

Questions :

- Pourquoi `COUNT(DISTINCT u.id)` ne serait-il pas le bon calcul du nombre de réservations ?
- Pourquoi un `INNER JOIN` exclut-il les livres sans utilisateur associé ?

### 5.3. Livres non réservés (partie semi-guidée)

Créez `BookRepository::countUnreservedBooks(): int`.

Une jointure externe gauche conserve les livres même lorsqu'ils n'ont pas d'utilisateur associé. Dans ce cas, les colonnes de l'utilisateur sont nulles.

Indices :

```php
->leftJoin('b.users', 'u')
->andWhere('u.id IS NULL')
```

À vous de compléter la sélection, la récupération du résultat et le typage de retour.

Vérifiez que :

```text
Nombre de livres réservés + nombre de livres non réservés = nombre total de livres
```

Vous pourrez ensuite discuter d'une autre approche : calculer le nombre de livres non réservés par soustraction, sans requête supplémentaire. Pour le TP, conservez d'abord les deux méthodes afin de pratiquer la jointure externe.

### 5.4. Répartition des livres par catégorie (partie guidée)

Il ne s'agit plus de retourner une seule valeur, mais plusieurs lignes composées du nom de la catégorie et du nombre de livres associés.

Voici la base de la requête à compléter dans `BookRepository` :

```php
public function countBooksByCategory(): array
{
    return $this->createQueryBuilder('b')
        ->select('c.name AS category')
        ->addSelect('COUNT(b.id) AS total')
        ->innerJoin('b.categories', 'c')
        // TODO : regrouper par identifiant et nom de catégorie
        // TODO : trier par total décroissant, puis par nom croissant
        ->getQuery()
        ->getScalarResult();
}
```

Consultez la documentation de `groupBy()`, `addGroupBy()`, `orderBy()` et `addOrderBy()`.

Regroupez par `c.id` et `c.name`, car deux catégories pourraient porter le même nom. Les alias `category` et `total` seront les clés des tableaux retournés. Exemple de forme de résultat :

```php
[
    ['category' => 'Science-fiction', 'total' => '2'],
    ['category' => 'Fantasy', 'total' => '1'],
]
```

Le type exact des valeurs scalaires peut dépendre de Doctrine et du pilote de base de données. Le service pourra convertir les compteurs en entiers avant de les transmettre au DTO.

**Attention :** cette requête part de `Book`. Elle n'inclut donc pas les catégories vides. C'est volontaire dans le périmètre obligatoire ; le compteur global des catégories, lui, les inclut.

### 5.5. Top 5 des livres réservés (en autonomie)

Créez `BookRepository::findTopReservedBooks(int $limit = 5): array`.

Le résultat doit contenir les clés `id`, `title` et `total`, par exemple :

```php
[
    ['id' => 1, 'title' => 'Dune', 'total' => 3],
    ['id' => 2, 'title' => 'Fondation', 'total' => 1],
]
```

Contraintes :

- Utilisez une jointure avec les utilisateurs et un comptage par livre.
- Regroupez par identifiant **et** titre (deux livres peuvent avoir le même titre).
- Triez par nombre de réservations décroissant puis par identifiant croissant pour départager les ex æquo.
- Limitez le nombre de lignes avec `setMaxResults($limit)` avant `getQuery()` ; utilisez une limite strictement positive (la valeur utilisée par le dashboard sera 5).
- Ne faites pas le tri ni la limitation en PHP après avoir récupéré toutes les données.
- Un livre sans réservation ne doit pas figurer dans ce classement.

> Point de contrôle : les huit méthodes scalaires ou tabulaires sont prêtes. Vous devez pouvoir expliquer la différence entre les résultats de `getSingleScalarResult()` et `getScalarResult()`.

---

## 6. Étape 4 — Organiser la récupération des données — 25 min

### 6.1. Architecture cible

```text
src/
├── Controller/Admin/DashboardController.php     (à modifier)
├── DTO/DashboardStatsDTO.php                    (à créer)
├── Service/StatisticsService.php               (à créer)
└── Repository/
    ├── BookRepository.php                       (à modifier)
    ├── CategoryRepository.php                   (à modifier)
    └── UserRepository.php                       (à modifier)

templates/admin/dashboard.html.twig             (à compléter)
```

```mermaid
flowchart TD
    A[GET /admin] --> B[DashboardController]
    B --> C[StatisticsService]
    C --> D[BookRepository]
    C --> E[UserRepository]
    C --> F[CategoryRepository]
    D --> G[(Base de données)]
    E --> G
    F --> G
    C --> H[DashboardStatsDTO]
    H --> B
    B --> I[Template Twig EasyAdmin]
```

Les repositories effectuent les requêtes. Le service rassemble leurs résultats et calcule les indicateurs dérivés. Le DTO transporte les données de lecture. Le Controller et Twig assurent leur restitution.

### 6.2. Construire le DTO

Créez `src/DTO/DashboardStatsDTO.php`. Utilisez un DTO en lecture seule et des types explicites. Voici la structure proposée :

```php
<?php

namespace App\DTO;

final readonly class DashboardStatsDTO
{
    public function __construct(
        public int $totalBooks,
        public int $reservedBooks,
        public int $unreservedBooks,
        public int $totalReservations,
        public int $totalUsers,
        public int $totalCategories,
        public float $reservationRate,
        public array $booksByCategory,
        public array $topReservedBooks,
    ) {}
}
```

Documentez la structure des tableaux avec des PHPDoc (`list<array{...}>`). Par exemple, `booksByCategory` peut être décrit par `list<array{category: string, total: int}>` une fois les valeurs normalisées.

### 6.3. Créer le service

Créez `src/Service/StatisticsService.php` avec les trois repositories injectés dans le constructeur. Le service doit exposer `getDashboardStats(): DashboardStatsDTO`.

```php
<?php

namespace App\Service;

use App\DTO\DashboardStatsDTO;
use App\Repository\BookRepository;
use App\Repository\CategoryRepository;
use App\Repository\UserRepository;

class StatisticsService
{
    public function __construct(
        private readonly BookRepository $bookRepository,
        private readonly CategoryRepository $categoryRepository,
        private readonly UserRepository $userRepository,
    ) {}

    public function getDashboardStats(): DashboardStatsDTO
    {
        $totalBooks = $this->bookRepository->countBooks();
        $reservedBooks = $this->bookRepository->countReservedBooks();

        // TODO : calculer le taux, y compris si $totalBooks vaut 0.
        // TODO : récupérer les autres indicateurs et normaliser les tableaux.
        // TODO : construire et retourner le DTO (arguments nommés conseillés).
    }
}
```

Le code ci-dessus est un squelette à compléter avant d'appeler la méthode. Le taux doit valoir `0.0` en l'absence de livre. Ne faites pas de division par zéro ; ne relancez pas les mêmes requêtes pour calculer le taux. Pour les résultats tabulaires, une boucle ou `array_map()` peut convertir les compteurs en `int` (ainsi que l'identifiant du classement si nécessaire).

Le service n'a pas besoin de gérer la persistance : c'est un cas d'utilisation en lecture seule.

### 6.4. Connecter le service au DashboardController

Injectez `StatisticsService` dans le **constructeur** du DashboardController (adaptez le constructeur existant). N'ajoutez pas de paramètre à `index()`, qui doit conserver sa signature.

```php
public function index(): Response
{
    return $this->render('admin/dashboard.html.twig', [
        'stats' => $this->statisticsService->getDashboardStats(),
    ]);
}
```

Vous pouvez utiliser temporairement `dump(stats)` dans Twig en environnement de développement pour examiner la structure, puis le retirer.

> Point de contrôle : le Controller transmet un seul objet DTO au template et ne contient aucune requête ni aucun calcul de statistique.

## 7. Étape 5 — Restituer les statistiques dans Twig — 25 min

Réalisez une interface lisible et responsive en utilisant les styles disponibles dans EasyAdmin. Aucun bundle supplémentaire ni bibliothèque graphique n'est obligatoire.

### 7.1. Cartes statistiques

Voici une première carte pour démarrer, à intégrer dans le bloc `main` :

```twig
<div class="row g-3 mb-4">
    <div class="col-12 col-md-6 col-xl-3">
        <div class="card h-100">
            <div class="card-body">
                <h2 class="h6">Nombre total de livres</h2>
                <p class="fs-2 fw-bold mb-0">{{ stats.totalBooks }}</p>
            </div>
        </div>
    </div>
    {# TODO : ajouter les autres cartes #}
</div>
```

Affichez les sept indicateurs globaux. Le taux de réservation doit être accompagné du symbole `%` et affiché avec au maximum deux décimales (consultez le filtre `number_format`). Une barre de progression est facultative.

### 7.2. Tableaux statistiques

Réalisez un tableau de répartition par catégorie en vous appuyant sur cet exemple :

```twig
<h2>Livres par catégorie</h2>
<table class="table">
    <thead>
        <tr>
            <th>Catégorie</th>
            <th>Nombre de livres</th>
        </tr>
    </thead>
    <tbody>
        {% for row in stats.booksByCategory %}
            <tr>
                <td>{{ row.category }}</td>
                <td>{{ row.total }}</td>
            </tr>
        {% else %}
            <tr><td colspan="2">Aucune donnée disponible.</td></tr>
        {% endfor %}
    </tbody>
</table>
```

À vous de construire le tableau du top 5. Prévoyez le cas où aucun livre n'est réservé. Si la base ne contient que deux livres réservés, le classement ne doit afficher que ces deux livres.

### 7.3. Résultat indicatif (données fictives)

```text
+-----------------------------------------------------------+
| Book Library — Statistiques                               |
+------------------+-------------------+--------------------+
| Livres : 250     | Réservés : 87     | Non réservés : 163 |
+------------------+-------------------+--------------------+
| Réservations :   | Utilisateurs :   | Catégories : 8     |
| 126              | 142               | Taux : 34,8 %      |
+------------------+-------------------+--------------------+
| Livres par catégorie     | Top 5 des livres réservés     |
| Science-fiction     75   | Dune                     18   |
| Fantasy             63   | Fondation                15   |
| ...                      | ...                           |
+-----------------------------------------------------------+
```

Les valeurs affichées doivent provenir exclusivement de la base, et non être codées en dur.

---

## 8. Étape 6 — Vérifier l'exactitude et la sécurité — 15 min

### 8.1. Jeu de référence

Sur une **base de développement ou de test dédiée**, créez manuellement via les CRUD ou à l'aide de fixtures un jeu de données contrôlé. Si vous utilisez une base déjà remplie, adaptez les valeurs attendues en fonction des données réellement présentes.

| Livre | Catégories | Utilisateurs associés |
| --- | --- | --- |
| Dune | Science-fiction, Aventure | U1, U2, U3 |
| Fondation | Science-fiction | U1 |
| Le Hobbit | Fantasy, Aventure | Aucun |
| 1984 | Science-fiction | Aucun |

Ajoutez une catégorie vide `Histoire`. Pour ce jeu de référence, supposons que U1, U2 et U3 sont les trois seuls comptes (dont un administrateur). Si un compte administrateur supplémentaire est nécessaire, le total des utilisateurs devient 4.

| Indicateur | Résultat de référence |
| --- | ---: |
| Livres | 4 |
| Livres réservés | 2 |
| Livres non réservés | 2 |
| Réservations | 4 |
| Utilisateurs | 3 (ou 4 selon le compte admin) |
| Catégories | 4 |
| Taux | 50 % |

Répartition attendue : Science-fiction (3), Aventure (2), Fantasy (1). Histoire est absente du tableau de répartition mais incluse dans le total des catégories. Le total des associations aux catégories est 6, et non 4. Classement : Dune (3), Fondation (1).

### 8.2. Grille de recette

| N° | Scénario | Résultat attendu | OK / KO |
| --- | --- | --- | --- |
| 1 | Connexion administrateur et accès à `/admin` | Dashboard affiché | |
| 2 | Accès anonyme à `/admin` | Redirection vers la connexion selon le firewall | |
| 3 | Compte `ROLE_USER` sans rôle admin | Accès refusé (403) | |
| 4 | Jeu de référence | Tous les résultats correspondent au tableau ci-dessus | |
| 5 | Ajouter un utilisateur à un livre déjà réservé | Réservations +1 ; livres réservés inchangés | |
| 6 | Réserver un livre auparavant non réservé | Réservations +1 ; réservés +1 ; non réservés −1 | |
| 7 | Retirer la dernière association d'un livre | Réservés −1 ; non réservés +1 | |
| 8 | Ajouter une catégorie vide | Total catégories +1 ; répartition inchangée | |
| 9 | Ajouter une catégorie à un livre déjà classé | Répartition modifiée ; total livres inchangé | |
| 10 | Aucun livre (sur base dédiée, avec admin conservé) | Compteurs livres/réservations à 0, taux 0 %, tableaux vides | |
| 11 | Livres présents mais aucune réservation | Taux 0 %, top vide, tous les livres non réservés | |
| 12 | Plus de 5 livres réservés, avec ex æquo | Au plus 5 lignes et ordre déterministe | |
| 13 | Accès aux CRUD et action de changement de mot de passe | Pas de régression du TP précédent | |

Pour le point sécurité, vérifiez la règle `access_control` protégeant `/admin` dans `config/packages/security.yaml`. Ne modifiez pas la politique d'accès pour faciliter vos tests. L'interface ne doit afficher ni mot de passe, ni hash, ni données personnelles inutiles.

## 9. Étape 7 — Audit des performances et numérique responsable — 20 min

Le but de cette étape est de **mesurer**, et pas seulement d'affirmer, qu'une agrégation est préférable lorsqu'on cherche un compteur.

Comparez deux implémentations du seul indicateur `totalBooks`, dans le service, sans changer le reste du dashboard :

**Version A — Chargement des entités**

```php
$totalBooks = count($this->bookRepository->findAll());
```

**Version B — Agrégation en base de données**

```php
$totalBooks = $this->bookRepository->countBooks();
```

Protocole :

1. Utilisez la même base de test et le même volume de données pour les deux versions (idéalement plusieurs centaines ou milliers de livres selon vos fixtures et votre machine).
2. Travaillez en environnement `dev`, avec le même compte et les mêmes réglages. Chargez la page une première fois pour limiter les effets de démarrage à froid.
3. Effectuez au moins trois chargements mesurés de `/admin` pour chaque version. Repérez la requête de comptage ou de chargement des livres dans le panneau Doctrine du Symfony Profiler.
4. Relevez les temps, la mémoire et le nombre de requêtes. Consignez également la forme du SQL généré (projection de colonnes ou `COUNT`). Utilisez la médiane des mesures de temps ; notez si la mémoire correspond à la page entière.
5. Vérifiez que les deux versions retournent le même total. Rétablissez ensuite la version agrégée.

| Critère | Version A : `findAll()` | Version B : `COUNT` |
| --- | --- | --- |
| Nombre de livres dans la base | | |
| SQL généré (extrait pertinent) | | |
| Nombre de requêtes de la page | | |
| Durée médiane de la requête étudiée | | |
| Durée médiane de la page | | |
| Pic mémoire PHP observé pour la page | | |
| Nombre de lignes attendues pour cette requête | | |
| Hydratation d'entités pour ce compteur ? | | |

Questions de synthèse :

- Le nombre de requêtes a-t-il changé pour ce comptage ? Pourquoi le nombre de requêtes ne suffit-il pas à évaluer une optimisation ?
- Quel volume de données est transféré entre le SGBD et PHP dans chaque cas ? Quels traitements PHP sont évités ?
- Pourquoi le temps SQL mesuré peut-il être proche alors que le coût d'hydratation est différent ?
- Les résultats de vos mesures sont-ils significatifs ? Quelles limites (volume, cache, bruit des mesures, autres traitements de la page) identifiez-vous ?

**Attendu :** une courte conclusion argumentée en lien avec la sobriété des traitements. Les mesures de temps et de mémoire ne constituent pas une mesure directe de consommation énergétique ou d'émissions carbone.

---

## 10. Approfondissements facultatifs

À réaliser seulement après validation du socle obligatoire.

### A — Composant Twig réutilisable

Construisez un Twig Component `StatCard` recevant un libellé et une valeur, éventuellement une unité et une icône. Remplacez vos cartes répétitives par ce composant.

### B — Tests automatisés

- Test d'intégration de `BookRepository` sur une base de test et un jeu de données déterministe : vérifiez notamment la différence entre réservations et livres réservés, les catégories multiples et le classement.
- Test unitaire de `StatisticsService` avec les repositories mockés : vérifiez le taux normal et le cas où le total est nul.
- Test fonctionnel du dashboard : vérifiez les accès administrateur et non administrateur.

Les tests ne doivent jamais modifier la base utilisée pour la démonstration ou la production.

### C — Inclure les catégories vides

Le modèle actuel possède `Book.categories` mais pas de collection inverse `Category.books`. Expliquez pourquoi un simple `leftJoin('b.categories', 'c')` depuis `Book` ne suffit pas à retrouver une catégorie sans livre.

Recherchez une solution : ajouter correctement le côté inverse de la relation Doctrine puis partir de `Category` avec un `LEFT JOIN`, ou étudier une requête DBAL sur la table d'association réelle. N'ajoutez pas une nouvelle relation indépendante et vérifiez l'impact sur le schéma. Avec le jeu de référence, Histoire doit apparaître avec 0 livre.

### D — Filtrage avec HAVING

Ajoutez une méthode retournant les catégories contenant au moins N livres. Utilisez un paramètre `:minimum` et `HAVING` sur le comptage agrégé. Expliquez la différence entre `WHERE` et `HAVING`.

### E — Réduire les allers-retours SQL

Recherchez comment récupérer dans une même requête le total des livres, le nombre de livres réservés et le nombre d'associations. Piste : partir de `Book`, utiliser une jointure gauche et étudier les agrégations conditionnelles ou une solution DBAL. Comparez les résultats, le nombre de requêtes et le coût ; une requête unique n'est pas automatiquement la meilleure solution. Attention aux doublons si plusieurs collections sont jointes simultanément.

### F — Représentation graphique

Explorez Symfony UX Chart.js pour afficher les livres par catégorie. Préférez un diagramme en barres : les catégories se chevauchent, elles ne constituent pas nécessairement les parts exclusives d'un ensemble. Conservez un tableau textuel accessible. Documentez les dépendances ajoutées et leur intérêt.

## 11. Livrables et critères de réussite

À rendre sur la branche `feat/admin-dashboard-stats` :

- Le code fonctionnel (repositories, service, DTO, Controller et template).
- Un fichier `docs/dashboard-statistics.md` contenant vos définitions d'indicateurs, la grille de recette complétée, les mesures comparatives et votre conclusion.
- Une capture du dashboard avec des données de démonstration, sans information personnelle réelle.
- Des commits explicites et un état Git propre ; poussez votre branche selon les consignes du formateur.

### Checklist avant rendu

- [ ] Le dashboard personnalisé est accessible via `/admin`.
- [ ] Les neuf indicateurs ou ensembles d'indicateurs sont restitués et exacts.
- [ ] Les requêtes d'agrégation se trouvent dans les repositories.
- [ ] Le service assemble les résultats et le DTO les transporte.
- [ ] Aucune entité n'est chargée uniquement pour effectuer un comptage dans la version finale.
- [ ] Les jointures ne produisent pas de comptages erronés.
- [ ] Les cas sans données et la division par zéro sont traités.
- [ ] Les restrictions d'accès et les fonctionnalités existantes sont conservées.
- [ ] La comparaison de performance est documentée avec des mesures réelles.
- [ ] Les fichiers de configuration secrets et les données de test personnelles ne sont pas versionnés.

## 12. Documentation de référence

- [EasyAdmin — Dashboards et templates personnalisés](https://symfony.com/bundles/EasyAdminBundle/current/dashboards.html)
- [EasyAdmin — Sécurité](https://symfony.com/bundles/EasyAdminBundle/current/security.html)
- [Doctrine ORM — QueryBuilder](https://www.doctrine-project.org/projects/doctrine-orm/en/current/reference/query-builder.html)
- [Doctrine ORM — DQL et modes de récupération des résultats](https://www.doctrine-project.org/projects/doctrine-orm/en/current/reference/dql-doctrine-query-language.html)
- [Symfony — Profiler](https://symfony.com/doc/current/profiler.html)
- [Symfony UX — Twig Component](https://symfony.com/bundles/ux-twig-component/current/index.html)
- [Symfony UX — Chart.js](https://symfony.com/bundles/ux-chartjs/current/index.html)

---

**À retenir :** une statistique fiable repose d'abord sur une définition métier claire, une requête correcte et des données de référence permettant de vérifier le résultat. Un tableau de bord est une restitution de ces informations, et non le lieu où elles doivent être calculées.
