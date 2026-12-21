<?php

namespace App\DTO;

/**
 * Contrat de réponse de l'endpoint `GET /api/stats`.
 *
 * Volontairement limité aux indicateurs du catalogue (livres, catégories,
 * auteurs) : aucune donnée liée aux utilisateurs ou aux réservations n'est exposée.
 */
final readonly class CatalogStatsDTO
{
    /**
     * @param \DateTimeImmutable                           $generatedAt     Date de calcul des indicateurs
     * @param int                                          $totalBooks      Nombre de livres du catalogue
     * @param int                                          $totalCategories Nombre de catégories
     * @param list<array{category: string, total: int}>    $booksByCategory Répartition des livres par catégorie (total décroissant)
     * @param list<array{author: string, total: int}>      $topAuthors      Auteurs les plus représentés (total décroissant)
     */
    public function __construct(
        public \DateTimeImmutable $generatedAt,
        public int $totalBooks,
        public int $totalCategories,
        public array $booksByCategory,
        public array $topAuthors,
    ) {}
}
