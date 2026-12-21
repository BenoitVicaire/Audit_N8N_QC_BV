<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Valide le jeton envoyé par un client machine (ex. n8n) sur le pare-feu `api`.
 *
 * Le client envoie `Authorization: Bearer <jeton>`. Le jeton attendu vient de
 * la variable d'environnement `API_STATS_TOKEN` (jamais en dur dans le code).
 * Si la variable est vide, l'API reste fermée : aucun jeton n'est accepté.
 */
final readonly class StatsAccessTokenHandler implements AccessTokenHandlerInterface
{
    /** Identifiant de l'utilisateur technique défini dans security.yaml (provider `api_user_provider`). */
    public const API_CLIENT_IDENTIFIER = 'api_client';

    public function __construct(
        #[Autowire('%env(API_STATS_TOKEN)%')]
        private string $expectedToken,
    ) {}

    /**
     * @throws BadCredentialsException si le jeton est absent de la configuration ou ne correspond pas
     */
    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        // hash_equals : comparaison en temps constant, pour ne pas révéler le jeton par mesure de durée.
        if ('' === $this->expectedToken || !hash_equals($this->expectedToken, $accessToken)) {
            throw new BadCredentialsException('Invalid API token.');
        }

        return new UserBadge(self::API_CLIENT_IDENTIFIER);
    }
}
