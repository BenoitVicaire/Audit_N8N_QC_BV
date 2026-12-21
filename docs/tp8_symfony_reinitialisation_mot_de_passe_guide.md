# TP 8 — Mot de passe oublié avec Symfony Mailer et Messenger

**Version guidée — support stagiaire CDA Bac+3/4**  
**Durée indicative :** 3 h pour le parcours principal ; 45 à 90 min pour les tests et approfondissements selon l'avancement.  
**Projet :** [symfony-cda31-26-01](https://github.com/mithridatem/symfony-cda31-26-01), branche `main` consultée pour ce TP.  
**Prérequis :** application fonctionnelle, authentification, comptes de test, base de données, serveur SMTP de test (Mailpit ou celui du cours), PHP et Composer compatibles avec le projet.

> Les extraits sont des points de départ. Les sections `TODO` doivent être complétées. Ne pas utiliser de comptes réels, ne jamais publier de jeton ou de mot de passe dans le dépôt. Ce TP local ne constitue pas une implémentation auditée prête pour la production.

## 1. Objectifs et scénario

Un utilisateur de la bibliothèque ne connaît plus son mot de passe. Il doit pouvoir demander un lien temporaire par courriel sans être connecté. Il ne s'agit pas de récupérer l'ancien mot de passe, mais de le remplacer par un nouveau mot de passe haché.

À la fin du TP, vous serez capables de :

- réutiliser un service existant et enrichir un template Twig ;
- construire deux formulaires publics et un service d'orchestration ;
- utiliser un bundle spécialisé pour générer et vérifier un jeton temporaire ;
- comparer le traitement synchrone et asynchrone d'un `TemplatedEmail` ;
- vérifier les comportements métier avec PHPUnit et les comportements HTTP avec des tests fonctionnels.

```mermaid
sequenceDiagram
    actor U as Utilisateur
    participant C as Controller
    participant S as PasswordResetService
    participant B as Bundle / Doctrine
    participant E as EmailService
    participant Q as Messenger
    participant W as Worker
    U->>C: POST /forgot-password
    C->>S: requestReset(email)
    S->>B: Recherche du compte et génération du jeton
    alt compte connu et demande autorisée
        S->>E: sendResetPasswordEmail(user, resetUrl)
        E->>Q: SendEmailMessage
    end
    C-->>U: Confirmation générique
    Q->>W: Traitement différé
    W-->>U: Mail contenant le lien (via SMTP)
    U->>C: GET /reset-password/link/{token}
    C-->>U: Redirection vers formulaire sans jeton dans URL
    U->>C: POST /reset-password
    C->>S: resetPassword(token, nouveauMotDePasse)
    S->>B: Vérification, changement et invalidation
    C-->>U: Redirection vers /login
```

## 2. Étape 0 — Analyser l'existant (15 min)

Partez de votre travail actuel ou de la branche `main` fournie par le formateur. Vérifiez que vous n'avez pas de modifications non sauvegardées avant toute manipulation Git.

```bash
git status
git switch main
git pull --ff-only
git switch -c feat/password-reset
composer install
php bin/console debug:router
php bin/console debug:messenger
```

Les fichiers ci-dessous existent déjà dans la branche consultée :

| Fichier | Ce que vous allez réutiliser |
| --- | --- |
| `src/Service/EmailService.php` | `sendEmail(User $user): void`, `MailerInterface`, `TemplatedEmail`, expéditeur `webapp@adrar.local` |
| `templates/emails/email.html.twig` | Contexte `expediteur`, `destinataire` et CSS inline |
| `assets/styles/email.css` | Mise en forme du courriel |
| `src/Controller/EmailController.php` | Route `/email` de démonstration |
| `src/Service/UserService.php` | `changePassword(User $user, string $plainPassword): void` |
| `src/Repository/UserRepository.php` | Recherche du compte par email |
| `templates/security/login.html.twig` | Page de connexion et emplacement du nouveau lien |
| `config/packages/messenger.yaml` | Transports `sync`, `async`, `failed` ; `SendEmailMessage` est routé vers `sync` |
| `config/packages/security.yaml` | Authentification par email et restriction des routes `/admin` |
| `tests/Controller/ChangePasswordTest.php` | Exemple existant de `WebTestCase` |

Le `composer.json` du dépôt cible Symfony 8.1 et contient déjà Mailer, Doctrine Messenger, MakerBundle et PHPUnit. Vérifiez votre propre version de PHP avec `php -v` et les exigences effectives avec `composer check-platform-reqs`.

**Questions :** qui construit le courriel ? Qui le transmet ? Où est stockée la demande lorsque le transport est asynchrone ? Pourquoi un utilisateur non connecté doit-il accéder aux deux formulaires ?

**Point de contrôle :** la connexion et l'envoi de mail existants fonctionnent. Ne créez pas de deuxième service de mail.

## 3. Étape 1 — Préparer le bundle de réinitialisation (20 min)

Le bundle `symfonycasts/reset-password-bundle` gère les jetons et leur persistance. Nous ne réimplémenterons pas la cryptographie. Le bundle annonce la compatibilité Symfony 8 ; Composer vérifie la compatibilité effective de vos dépendances.

```bash
composer require symfonycasts/reset-password-bundle
```

### 3.1 Générer uniquement le socle technique à réutiliser

Pour cette version guidée, on autorise Maker à produire une base dans une **branche de travail temporaire**. Les contrôleurs et formulaires générés ne seront pas repris : vous allez les écrire vous-mêmes. Effectuez ces manipulations à partir d'une branche propre après avoir enregistré l'installation du bundle.

```bash
git add composer.json composer.lock symfony.lock config/
git diff --cached
git commit -m "Install reset password bundle"
git switch -c tp/reset-scaffold
php bin/console make:reset-password
```

Sélectionnez l'entité `App\Entity\User`, l'adresse email comme identifiant si la question est posée, puis utilisez un expéditeur fictif. N'exécutez pas encore la migration dans cette branche temporaire. Examinez les fichiers générés avec `git status` : les noms exacts peuvent varier selon MakerBundle.

Dans le cas standard, enregistrez **seulement** ces trois fichiers (adaptez les chemins aux fichiers réellement générés) :

```bash
git add src/Entity/ResetPasswordRequest.php src/Repository/ResetPasswordRequestRepository.php config/packages/reset_password.yaml
git commit -m "Generate reset request persistence scaffold"
```

Revenez à la branche du TP et récupérez ces fichiers :

```bash
git switch feat/password-reset
git restore --source=tp/reset-scaffold -- src/Entity/ResetPasswordRequest.php src/Repository/ResetPasswordRequestRepository.php config/packages/reset_password.yaml
```

**Important :** les fichiers générés non suivis peuvent rester présents lors d'un changement de branche. Avec `git status`, identifiez et supprimez uniquement les contrôleurs, formulaires et templates nouvellement générés dont vous ne souhaitez pas vous servir. Ne supprimez pas les fichiers préexistants. Si Maker propose d'écraser un fichier existant, refusez. Le formateur peut aussi fournir les trois fichiers d'infrastructure directement pour éviter les manipulations Git.

### 3.2 Configurer les demandes

Dans `config/packages/reset_password.yaml` :

```yaml
symfonycasts_reset_password:
    request_password_repository: App\Repository\ResetPasswordRequestRepository
    lifetime: 1800
    throttle_limit: 1800
    enable_garbage_collection: true
```

La durée de vie est de 30 minutes. Ici, une nouvelle demande est limitée tant qu'une demande récente reste en cours. Cela simplifie le TP ; en production, une politique de renvoi adaptée est nécessaire.

```bash
php bin/console make:migration
php bin/console doctrine:migrations:migrate
php bin/console debug:config symfonycasts_reset_password
```

Relisez la migration avant de l'exécuter. Identifiez les champs de l'entité générée, le sélecteur, le hash du jeton, l'expiration et la relation vers `User`.

**Point de contrôle :** la table de demandes existe ; le bundle est configuré. Le jeton complet reçu par mail ne doit pas être enregistré en clair dans cette table.

## 4. Étape 2 — Construire le formulaire de demande (20 min)

### 4.1 Créer `src/Form/ForgotPasswordType.php`

```php
<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class ForgotPasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('email', EmailType::class, [
            'label' => 'Adresse électronique',
            'constraints' => [
                new Assert\NotBlank(),
                new Assert\Email(),
                new Assert\Length(max: 180),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_protection' => true]);
    }
}
```

Le formulaire n'est pas lié à l'entité `User` : il ne modifie pas un compte. `$form->getData()` retourne un tableau contenant `email`.

### 4.2 Créer `src/Controller/PasswordResetController.php`

```php
<?php

namespace App\Controller;

use App\Form\ForgotPasswordType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class PasswordResetController extends AbstractController
{
    #[Route('/forgot-password', name: 'app_forgot_password', methods: ['GET', 'POST'])]
    public function request(Request $request): Response
    {
        $form = $this->createForm(ForgotPasswordType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $email = $form->getData()['email'];
            // TODO (étape 5) : appeler PasswordResetService.

            return $this->redirectToRoute('app_forgot_password_sent');
        }

        return $this->render('security/forgot_password.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/forgot-password/sent', name: 'app_forgot_password_sent', methods: ['GET'])]
    public function sent(): Response
    {
        return $this->render('security/forgot_password_sent.html.twig');
    }
}
```

### 4.3 Créer les templates

`templates/security/forgot_password.html.twig` :

```twig
{% extends 'base.html.twig' %}
{% block title %}Mot de passe oublié{% endblock %}
{% block body %}
    <h1>Mot de passe oublié</h1>
    {{ form_start(form) }}
        {{ form_row(form.email) }}
        <button type="submit">Envoyer la demande</button>
    {{ form_end(form) }}
    <a href="{{ path('app_login') }}">Retour à la connexion</a>
{% endblock %}
```

`templates/security/forgot_password_sent.html.twig` : reprenez `base.html.twig` et affichez **toujours** le même texte : « Si un compte correspond à cette adresse, un lien de réinitialisation vous sera envoyé. » Ajoutez un lien vers la connexion.

Dans `templates/security/login.html.twig`, ajoutez sous le formulaire :

```twig
<a href="{{ path('app_forgot_password') }}">Mot de passe oublié ?</a>
```

Les routes sont publiques dans la configuration `main` consultée (seul `/admin` est restreint). Si votre version impose une authentification générale, ajoutez avant la règle générale :

```yaml
# Extrait de security.yaml : conserver toutes les autres règles.
access_control:
    - { path: '^/(forgot-password|reset-password)(/|$)', roles: PUBLIC_ACCESS }
    - { path: '^/admin', roles: ROLE_ADMIN }
```

**Point de contrôle :** en navigation privée, ouvrez le formulaire, soumettez une adresse valide puis une adresse invalide. Vérifiez que le champ CSRF est présent. Aucun email n'est envoyé à cette étape : c'est normal.

## 5. Étape 3 — Enrichir le service de mail existant (20 min)

Dans `src/Service/EmailService.php`, conservez le constructeur et `sendEmail()`. Ajoutez cette méthode à compléter :

```php
public function sendResetPasswordEmail(User $user, string $resetUrl): void
{
    $email = new TemplatedEmail()
        ->from('webapp@adrar.local')
        // TODO : destinataire = adresse du User
        ->subject('Réinitialisation de votre mot de passe')
        // TODO : sélectionner emails/reset_password.html.twig
        ->context([
            'expediteur' => 'webapp@adrar.local',
            'destinataire' => $user->getEmail(),
            'resetUrl' => $resetUrl,
        ]);

    // TODO : transmettre le TemplatedEmail au MailerInterface injecté.
}
```

Aide : relisez `sendEmail(User $user)`. Les trois opérations attendues sont `to()`, `htmlTemplate()` et `send()`. N'ajoutez ni entité Doctrine, ni objet de requête HTTP au contexte Twig : uniquement des données sérialisables.

**Gestion des erreurs :** le service existant intercepte `TransportExceptionInterface` et affiche son message avec `echo`. Ne reproduisez pas cette pratique : le nouveau service doit laisser remonter l'échec de mise en file (ou d'envoi synchrone), sans exposer de détails à l'utilisateur. En asynchrone, l'erreur SMTP survient dans le worker ; Messenger gère les nouvelles tentatives. Une exception de mise en file n'est pas nécessairement une `TransportExceptionInterface` de Mailer.

### Template du nouveau mail

Créez `templates/emails/reset_password.html.twig`, en reprenant le mécanisme CSS existant :

```twig
{% apply inline_css(source('@styles/email.css')) %}
    <h1>Réinitialisation du mot de passe</h1>
    <p>Bonjour {{ destinataire }},</p>
    <p>Une demande de réinitialisation a été effectuée.</p>
    <p><a href="{{ resetUrl }}">Choisir un nouveau mot de passe</a></p>
    <p>Le lien est valable 30 minutes à partir de la demande.</p>
    <p>Si vous n'êtes pas à l'origine de cette demande, ignorez ce message.</p>
{% endapply %}
```

**Question :** pourquoi transmettre une URL complète au template plutôt que lui transmettre l'entité `User` ou utiliser `path()` ? Le mail peut être rendu dans un autre processus, sans contexte HTTP.

## 6. Étape 4 — Préparer les routes de réinitialisation (15 min)

Dans `PasswordResetController`, ajoutez les imports `App\Form\ResetPasswordType` (créé à l'étape 7) et les deux méthodes suivantes. La route du lien place le jeton en session puis redirige vers une URL sans jeton. Elle ne modifie pas le compte et ne consomme pas le jeton.

```php
#[Route('/reset-password/link/{token}', name: 'app_reset_password_link', methods: ['GET'])]
public function link(string $token, Request $request): Response
{
    $request->getSession()->set('password_reset_token', $token);
    $response = $this->redirectToRoute('app_reset_password');
    $response->headers->set('Referrer-Policy', 'no-referrer');
    $response->headers->set('Cache-Control', 'no-store');

    return $response;
}

#[Route('/reset-password', name: 'app_reset_password', methods: ['GET', 'POST'])]
public function reset(Request $request): Response
{
    // TODO : vérifier le jeton et traiter le formulaire à l'étape 8.
    return new Response('Formulaire à construire');
}
```

```bash
php bin/console debug:router app_reset_password_link
```

Le paramètre `token` est une preuve d'autorisation temporaire, pas un identifiant utilisateur. Ne le placez pas dans le formulaire, les logs ou les messages flash. Configurez aussi les journaux du serveur et du proxy pour ne pas enregistrer cette URL en clair en production.

## 7. Étape 5 — Orchestrer la demande de réinitialisation (25 min)

### 7.1 Configurer l'origine de confiance

Dans `.env.local`, configurez l'origine réelle de votre serveur local, par exemple :

```dotenv
APP_RESET_ORIGIN=http://127.0.0.1:8000
```

Adaptez le port et le protocole à votre serveur. L'origine ne contient pas de chemin, ni de slash final. En production, utiliser une origine HTTPS fixe, définie par l'exploitant. Ajoutez aussi une valeur de test dans `.env.test` si nécessaire. Ne construisez pas le domaine à partir d'un en-tête `Host` fourni par le client.

### 7.2 Créer `src/Service/PasswordResetService.php`

```php
<?php

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

class PasswordResetService
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly ResetPasswordHelperInterface $resetPasswordHelper,
        private readonly EmailService $emailService,
        private readonly UrlGeneratorInterface $urlGenerator,
        #[Autowire('%env(APP_RESET_ORIGIN)%')]
        private readonly string $resetOrigin,
    ) {}

    public function requestReset(string $email): void
    {
        // TODO 1 : chercher le compte avec findOneBy(['email' => $email]).
        // TODO 2 : si aucun compte, retourner immédiatement sans envoyer de mail.

        try {
            // TODO 3 : générer le jeton avec le helper pour le compte trouvé.
            // $resetToken = ...;
        } catch (ResetPasswordExceptionInterface) {
            // Exemple : nouvelle demande trop rapprochée.
            // Ne pas révéler cette information à l'utilisateur anonyme.
            return;
        }

        // TODO 4 : générer le chemin de la route app_reset_password_link.
        // $path = ...;
        // TODO 5 : préfixer avec l'origine configurée et appeler EmailService.
    }
}
```

**Aides techniques :**

```php
$resetToken = $this->resetPasswordHelper->generateResetToken($user);

$path = $this->urlGenerator->generate(
    'app_reset_password_link',
    ['token' => $resetToken->getToken()],
    UrlGeneratorInterface::ABSOLUTE_PATH
);

$resetUrl = rtrim($this->resetOrigin, '/') . $path;
```

Dans le scénario standard à la racine du site, le chemin est relatif à l'origine et le domaine reste fixé par la configuration. Si le projet utilise un préfixe de déploiement, vérifier le chemin généré. Le bundle persiste la demande avant l'appel à `EmailService`.

### 7.3 Relier le contrôleur au service

Dans `PasswordResetController::request()`, injectez `PasswordResetService $passwordResetService` dans la signature, importez la classe puis remplacez le TODO par :

```php
$passwordResetService->requestReset($email);
```

Pour le TP, une panne d'infrastructure doit être traitée par une réponse générique et une alerte interne (ne pas journaliser l'adresse, le lien ou le jeton). Ne laissez pas une exception SMTP ou de mise en file produire une réponse différente uniquement pour les comptes existants. Un échec de mise en file après persistance peut laisser un jeton actif sans courriel : notez ce risque et discutez d'une stratégie de reprise (suppression contrôlée de la demande ou outbox transactionnelle).

**Point de contrôle en mode synchrone :** avec le transport `sync` d'origine, effectuez une demande pour un compte fictif existant. Vérifiez le courriel dans votre boîte de test, le lien absolu, la présence de la demande en base. Une adresse inconnue doit conduire à la même confirmation et ne générer aucun mail. Ne testez pas les deux demandes successives avec le même compte sans tenir compte de `throttle_limit`.

## 8. Étape 6 — Passer de sync à async (20 min)

Dans `config/packages/messenger.yaml`, modifiez uniquement la ligne de routage de Mailer :

```yaml
framework:
    messenger:
        routing:
            Symfony\Component\Mailer\Messenger\SendEmailMessage: async
```

Conservez les transports existants, le bus, les autres routes et `failure_transport: failed`. Cette modification concerne **tous** les messages `SendEmailMessage`, y compris les mails d'activation existants.

Vérifiez `MESSENGER_TRANSPORT_DSN` dans votre environnement (pour le transport Doctrine, une valeur typique est `doctrine://default?queue_name=async`). Ne remplacez pas une configuration opérationnelle sans raison. Vérifiez aussi `MAILER_DSN`, qui correspond au SMTP de test, et non à la file Messenger.

```bash
php bin/console debug:config framework messenger
php bin/console messenger:setup-transports
php bin/console messenger:stats
```

### Expérience à réaliser

1. Arrêter les workers de test (Ctrl+C dans le terminal concerné).
2. Noter le nombre de messages en attente.
3. Soumettre une demande pour un nouveau compte fictif éligible.
4. Vérifier la confirmation HTTP, la file et l'absence de nouveau mail dans la boîte de test.
5. Démarrer le worker dans un deuxième terminal :

```bash
php bin/console messenger:consume async -v --time-limit=120
```

6. Vérifier que le message quitte la file et que le mail est reçu.

Ne faites pas de dump du corps sérialisé : le lien de réinitialisation peut se trouver en clair dans `messenger_messages`, y compris dans la file d'échecs. Le contexte Twig est sérialisé et le rendu est susceptible d'être différé jusqu'au worker. Une file lente réduit la durée utile du lien.

| Observation | Sync | Async |
| --- | --- | --- |
| Réponse HTTP attend le SMTP ? | À compléter | À compléter |
| Worker nécessaire ? | À compléter | À compléter |
| Lieu de l'échec SMTP ? | À compléter | À compléter |
| Code EmailService modifié ? | À compléter | À compléter |

**Point de contrôle :** le même service fonctionne dans les deux modes. Expliquez pourquoi aucun `MessageHandler` personnalisé n'est nécessaire pour l'envoi simple.

## 9. Étape 7 — Créer le formulaire du nouveau mot de passe (15 min)

`src/Form/ResetPasswordType.php` :

```php
<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class ResetPasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('plainPassword', RepeatedType::class, [
            'type' => PasswordType::class,
            'first_options' => [
                'label' => 'Nouveau mot de passe',
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Length(min: 12, max: 128),
                ],
                'attr' => ['autocomplete' => 'new-password'],
            ],
            'second_options' => [
                'label' => 'Confirmer le mot de passe',
                'attr' => ['autocomplete' => 'new-password'],
            ],
            'invalid_message' => 'Les mots de passe doivent être identiques.',
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_protection' => true]);
    }
}
```

La politique de 12 caractères est un exemple pour le TP ; harmonisez-la avec la politique de création et de modification des comptes. Aucun mot de passe en clair ne doit être écrit dans l'entité persistée.

Créez `templates/security/reset_password.html.twig` avec `form_start`, `form_row(form.plainPassword)`, un bouton et `form_end`, comme à l'étape 2.

## 10. Étape 8 — Valider le jeton et changer le mot de passe (30 min)

### 8.1 Réutiliser `UserService::changePassword()`

Le dépôt contient déjà le hachage du mot de passe et `flush()`. Cependant, le `catch (ORMException $e)` vide peut masquer un échec. Avant de réutiliser cette méthode, supprimez le `try/catch` vide et les anciens TODO ; laissez l'exception remonter. Vérifiez aussi les appels depuis EasyAdmin pour qu'ils traitent correctement un échec sans afficher de faux succès.

```php
public function changePassword(User $user, string $plainPassword): void
{
    $user->setPassword($this->hash->hashPassword($user, $plainPassword));
    $this->em->flush();
}
```

### 8.2 Enrichir `PasswordResetService`

Ajoutez `UserService`, `EntityManagerInterface` et `ResetPasswordRequestRepository` à son constructeur, avec les imports correspondants.

```php
public function validateToken(string $token): User
{
    $user = $this->resetPasswordHelper->validateTokenAndFetchUser($token);
    if (!$user instanceof User) {
        throw new \LogicException('Type utilisateur inattendu.');
    }
    return $user;
}

public function resetPassword(string $token, string $plainPassword): void
{
    $this->em->wrapInTransaction(function () use ($token, $plainPassword): void {
        // TODO 1 : valider à nouveau le jeton et récupérer le User.
        // TODO 2 : appeler UserService::changePassword().
        // TODO 3 : invalider toutes les demandes de ce User avec le repository.
    });
}
```

Aide : `$this->resetPasswordRequestRepository->removeRequests($user)` supprime les demandes du compte. Le helper possède aussi `removeResetRequest($token)` pour une demande individuelle. La transaction doit englober le changement et l'invalidation ; ne pas absorber d'exception Doctrine. Tous les services doivent employer le même EntityManager.

Le parcours principal vise les demandes successives, pas les requêtes simultanées : la transaction seule ne garantit pas l'usage unique en concurrence. Voir l'approfondissement en fin de TP avant tout déploiement.

### 8.3 Compléter le contrôleur

Importez `ResetPasswordType`, `PasswordResetService` et `ResetPasswordExceptionInterface`. Remplacez le corps de la méthode `reset()` et ajoutez `PasswordResetService $passwordResetService` à sa signature.

```php
$session = $request->getSession();
$token = $session->get('password_reset_token');

try {
    if (!is_string($token) || $token === '') {
        return $this->redirectToRoute('app_forgot_password');
    }

    $passwordResetService->validateToken($token);

    $form = $this->createForm(ResetPasswordType::class);
    $form->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {
        $plainPassword = $form->getData()['plainPassword'];
        // TODO : appeler resetPassword() avec le jeton et le mot de passe.
        // TODO : retirer password_reset_token de la session.
        // TODO : rediriger vers app_login (sans connexion automatique).
    }

    $response = $this->render('security/reset_password.html.twig', [
        'form' => $form->createView(),
    ]);
    $response->headers->set('Referrer-Policy', 'no-referrer');
    $response->headers->set('Cache-Control', 'no-store');
    return $response;
} catch (ResetPasswordExceptionInterface) {
    $session->remove('password_reset_token');
    // TODO : message générique « Lien invalide ou expiré » via flash si pris en charge.
    return $this->redirectToRoute('app_forgot_password');
}
```

Appliquez aussi `Referrer-Policy: no-referrer` et `Cache-Control: no-store` aux redirections de cette méthode (utilisez une méthode privée ou un listener commun). Ne rendez jamais le formulaire si le jeton est invalide. Ne capturez pas les exceptions de persistance comme si elles étaient des jetons invalides ; traiter l'échec séparément sans faux succès.

**Point de contrôle :** ouvrir le mail, suivre le lien, vérifier l'URL nettoyée, saisir le nouveau mot de passe et se reconnecter. L'ancien mot de passe et le lien déjà utilisé doivent être refusés. Une simple visite GET ne change rien en base.

## 11. Étape 9 — Renforcer le testing (30 à 60 min)

### 11.1 Test unitaire guidé : adresse inconnue

Créez `tests/Unit/Service/PasswordResetServiceTest.php`. Complétez le test avec toutes les dépendances ajoutées à l'étape 8. Utilisez un mock uniquement pour les interactions dont vous voulez vérifier l'appel, un stub pour les autres.

```php
<?php

namespace App\Tests\Unit\Service;

use App\Repository\UserRepository;
use App\Repository\ResetPasswordRequestRepository;
use App\Service\EmailService;
use App\Service\PasswordResetService;
use App\Service\UserService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

class PasswordResetServiceTest extends TestCase
{
    public function testUnknownEmailDoesNotGenerateTokenOrSendEmail(): void
    {
        // Arrange
        $users = $this->createMock(UserRepository::class);
        $users->expects(self::once())
            ->method('findOneBy')
            ->with(['email' => 'unknown@example.test'])
            ->willReturn(null);

        $helper = $this->createMock(ResetPasswordHelperInterface::class);
        $helper->expects(self::never())->method('generateResetToken');

        $emails = $this->createMock(EmailService::class);
        $emails->expects(self::never())->method('sendResetPasswordEmail');

        $service = new PasswordResetService(
            userRepository: $users,
            resetPasswordHelper: $helper,
            emailService: $emails,
            urlGenerator: $this->createStub(UrlGeneratorInterface::class),
            resetOrigin: 'https://library.example.test',
            // Adapter les noms aux propriétés de votre constructeur.
            userService: $this->createStub(UserService::class),
            em: $this->createStub(EntityManagerInterface::class),
            resetPasswordRequestRepository: $this->createStub(ResetPasswordRequestRepository::class),
        );

        // Act
        $service->requestReset('unknown@example.test');

        // Assert : PHPUnit vérifie les attentes once() et never().
    }
}
```

### 11.2 Tests unitaires à construire

| Test | Arrange | Assert |
| --- | --- | --- |
| Adresse connue | User de test, helper qui retourne un ResetPasswordToken, générateur de route simulé | Génération une fois, appel à EmailService avec le bon User et l'URL absolue |
| Jeton refusé | Helper qui lève une exception spécifique du bundle (ex. `InvalidResetPasswordTokenException`) | `expectException()` avant l'acte ; aucun changement de mot de passe |
| EmailService | User fictif et mock de `MailerInterface` | `send()` une fois ; inspecter `TemplatedEmail` avec `self::callback()` |
| Échec de mail | Mock Mailer qui lève une exception | L'exception n'est pas masquée dans `EmailService` |

Pour le premier test, consultez la signature du constructeur de `ResetPasswordToken` dans la version installée (`vendor/symfonycasts/reset-password-bundle/src/Model/ResetPasswordToken.php`). Ne simulez pas une classe finale avec un mock.

Exemple d'assertion sur le courriel, à intégrer à votre test :

```php
$mailer->expects(self::once())
    ->method('send')
    ->with(self::callback(static function ($message): bool {
        return $message instanceof \Symfony\Bridge\Twig\Mime\TemplatedEmail
            && $message->getSubject() === 'Réinitialisation de votre mot de passe'
            && $message->getHtmlTemplate() === 'emails/reset_password.html.twig'
            && $message->getContext()['resetUrl'] === 'https://library.example.test/reset-password/link/fake-token';
    }));
```

Complétez la vérification du destinataire avec `getTo()[0]->getAddress()`. Le jeton factice de ce test n'autorise aucun accès.

```bash
php bin/phpunit tests/Unit/Service/PasswordResetServiceTest.php
php bin/phpunit
```

### 11.3 Tester le cas d'utilisation en HTTP

Dans un environnement de test séparé, utilisez `WebTestCase`, une base de test et des fixtures. Dans `config/packages/messenger.yaml`, ajoutez ou fusionnez un bloc de test :

```yaml
when@test:
    framework:
        messenger:
            transports:
                async: 'in-memory://'
                failed: 'in-memory://'
```

Le routage doit rester `SendEmailMessage: async`. Le transport en mémoire ne fait aucun envoi SMTP et permet d'inspecter l'enveloppe.

Squelette d'un test fonctionnel (préparez un compte de test connu avant l'envoi) :

```php
$client = self::createClient();
$client->disableReboot();
$crawler = $client->request('GET', '/forgot-password');
$form = $crawler->selectButton('Envoyer la demande')->form();
$form['forgot_password[email]'] = 'reader@example.test';
$client->submit($form);
self::assertResponseRedirects('/forgot-password/sent');

$transport = self::getContainer()->get('messenger.transport.async');
self::assertCount(1, $transport->getSent());
```

Pour une adresse inconnue, attendre zéro message. Réinitialisez les fixtures et le transport entre tests, utilisez une adresse distincte par scénario ou purgez les demandes précédentes. Ce test prouve le dispatch, pas la réception SMTP. Le test manuel Mailpit complète cette vérification.

### 11.4 Recette de validation

| Scénario | Attendu | OK |
| --- | --- | --- |
| Utilisateur anonyme | Accède aux formulaires publics | ☐ |
| Adresse mal formée | Validation refusée | ☐ |
| Adresse inconnue | Confirmation générique, pas de mail | ☐ |
| Adresse connue | Même confirmation, mail en file | ☐ |
| Worker arrêté puis relancé | Mail reçu uniquement après traitement | ☐ |
| Jeton modifié ou expiré | Aucun changement de mot de passe | ☐ |
| GET du lien | Aucun changement ni consommation du jeton | ☐ |
| Confirmation de mot de passe différente | Formulaire invalide | ☐ |
| CSRF invalide | Aucun changement | ☐ |
| Jeton valide puis réutilisé | Premier changement OK, second refusé | ☐ |
| Ancien et nouveau mot de passe | Ancien refusé, nouveau accepté | ☐ |

Pour tester l'expiration localement, fixez temporairement `lifetime: 10`, créez une nouvelle demande éligible, attendez son expiration, puis vérifiez le refus. Rétablissez 1800 secondes ensuite. Un changement de configuration n'altère pas les dates déjà stockées.

## 12. Approfondissements — Résilience et sécurité (selon avancement)

### A. Observer les retries

Le projet configure déjà `max_retries: 3`, `multiplier: 2` et la file `failed`.

Sur l'environnement local isolé, mettez le SMTP de test hors service, envoyez une demande éligible, puis démarrez le worker. Observez les tentatives sans afficher les corps des messages. La première tentative est distincte des trois nouvelles tentatives. Vérifiez le nombre d'échecs avec `php bin/console messenger:failed:show --stats`. Rétablissez le SMTP, puis utilisez `messenger:failed:retry` avec l'identifiant du message de test si le jeton est encore valable ; sinon supprimez le message de test expiré avec `messenger:failed:remove` et générez une demande neuve. Consultez `--help` avant d'utiliser ces commandes. Les détails d'exception peuvent contenir des secrets, ne les publiez pas.

### B. Limiter les demandes anonymes (guidé)

```bash
composer require symfony/rate-limiter
```

Fusionnez dans la configuration `framework` existante (par exemple `config/packages/rate_limiter.yaml`) :

```yaml
framework:
    rate_limiter:
        reset_by_ip:
            policy: sliding_window
            limit: 10
            interval: '15 minutes'
        reset_by_email:
            policy: sliding_window
            limit: 3
            interval: '15 minutes'
```

Injectez dans l'action de demande les deux `RateLimiterFactory` en utilisant `#[Autowire(service: 'limiter.reset_by_ip')]` et `#[Autowire(service: 'limiter.reset_by_email')]`. Importez `Symfony\Component\RateLimiter\RateLimiterFactory` et `Symfony\Component\DependencyInjection\Attribute\Autowire`.

Après validation du formulaire et avant la recherche utilisateur, consommez une unité dans chaque limiteur : `$ipLimiter->create($request->getClientIp() ?? 'unknown')->consume(1)->isAccepted()` et `$emailLimiter->create(hash('sha256', strtolower(trim($email))))->consume(1)->isAccepted()`. Utilisez la même normalisation que la politique d'identité du projet (le hash simple n'anonymise pas une adresse prévisible). N'exécutez la demande que si les deux sont acceptées ; retournez toujours la même confirmation. Configurez les proxies de confiance correctement et évitez des limites permettant de bloquer durablement un compte. Le throttle du bundle ne protège pas à lui seul les adresses inconnues ou la charge globale.

### C. Audit avant production

- Tester la non-divulgation du compte (contenu, statut, redirection et différences de durée). Une réponse identique ne suffit pas à supprimer les canaux temporels ; envisager un traitement différé de la demande ou une autre stratégie mesurée.
- Renforcer l'atomicité et l'usage unique : sérialiser les modifications pour un même utilisateur, par exemple verrou pessimiste de la ligne `User` dans une transaction puis nouvelle validation du jeton après acquisition du verrou ; toutes les voies de modification pertinentes doivent respecter le même protocole. Vérifier l'isolation, le comportement ORM et le SGBD. Écrire un test concurrent sur deux connexions. SQLite et les autres SGBD n'offrent pas tous les mêmes garanties. Une transaction seule n'est pas suffisante.
- Invalider les demandes existantes aussi en cas de changement d'adresse mail ou de mot de passe par les autres fonctionnalités (profil, EasyAdmin) ; vérifier les sessions et autres identifiants d'authentification existants.
- Protéger la file Doctrine, la file d'échecs, les journaux et la boîte SMTP ; appliquer rétention, droits minimaux, HTTPS et gestion sûre des liens. Restreindre ou désactiver `/email` de démonstration en production.
- Assurer la reprise d'un échec entre la création de demande et le dispatch ; évaluer une outbox transactionnelle. Évaluer les doublons en cas de retry et le délai d'expiration.

## 13. Livrables et autoévaluation

- Branche Git contenant les modifications, migrations et tests ; aucun secret.
- README court expliquant les configurations et les commandes de démarrage du worker.
- Résultats des tests unitaires et fonctionnels (et CI si disponible).
- Tableau de comparaison sync/async et deux limites de l'implémentation.

| Critère | Acquis | À retravailler |
| --- | --- | --- |
| Réutilisation des services et séparation des responsabilités | ☐ | ☐ |
| Formulaires, templates et navigation | ☐ | ☐ |
| Gestion des jetons et hachage | ☐ | ☐ |
| Fonctionnement Messenger et gestion des erreurs | ☐ | ☐ |
| Tests pertinents et reproductibles | ☐ | ☐ |
| Justification des choix et identification des limites | ☐ | ☐ |

## Références

- [Dépôt du cours : EmailService](https://github.com/mithridatem/symfony-cda31-26-01/blob/main/src/Service/EmailService.php)
- [Dépôt du cours : UserService](https://github.com/mithridatem/symfony-cda31-26-01/blob/main/src/Service/UserService.php)
- [Dépôt du cours : Messenger](https://github.com/mithridatem/symfony-cda31-26-01/blob/main/config/packages/messenger.yaml)
- [Symfony 8.1 — Mailer](https://symfony.com/doc/8.1/mailer.html)
- [Symfony 8.1 — Messenger](https://symfony.com/doc/8.1/messenger.html)
- [Symfony — Password Hashing and Verification](https://symfony.com/doc/8.1/security/passwords.html)
- [SymfonyCasts ResetPasswordBundle](https://github.com/SymfonyCasts/reset-password-bundle)
- [Symfony — Rate Limiter](https://symfony.com/doc/8.1/rate_limiter.html)
- [OWASP — Forgot Password Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html)
