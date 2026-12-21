<?php

namespace App\Controller\Api;

use App\Service\StatisticsService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Point d'entrée en lecture seule consommé par les automatisations (n8n).
 *
 * Protégé par le pare-feu `api` (jeton Bearer, sans session) : voir config/packages/security.yaml.
 */
#[IsGranted('ROLE_API')]
final class StatsController extends AbstractController
{
    public function __construct(private readonly StatisticsService $statistics) {}

    /**
     * Retourne les indicateurs du catalogue pour le rapport hebdomadaire.
     *
     * Requête : `GET /api/stats?topAuthors=5` avec `Authorization: Bearer <jeton>`.
     *
     * Réponses :
     *  - 200 : JSON conforme à {@see \App\DTO\CatalogStatsDTO}
     *  - 401 : jeton absent ou invalide
     *  - 404 : `topAuthors` hors de l'intervalle 1-50 ou non entier
     *
     * @param int $topAuthors Nombre d'auteurs retournés dans `topAuthors` (1 à 50, défaut 5)
     */
    #[Route('/api/stats', name: 'api_stats', methods: ['GET'])]
    public function __invoke(
        #[MapQueryParameter(options: ['min_range' => 1, 'max_range' => 50])]
        int $topAuthors = 5,
    ): JsonResponse {
        $response = $this->json($this->statistics->getCatalogStats($topAuthors));
        // Indicateurs calculés à la demande : ne jamais les servir depuis un cache intermédiaire.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
