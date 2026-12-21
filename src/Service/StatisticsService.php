<?php

namespace App\Service;

use App\DTO\CatalogStatsDTO;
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

    /**
     * Calcule les indicateurs du catalogue exposés par l'API `GET /api/stats`.
     *
     * Les totaux sont convertis en entiers (le SGBD peut les renvoyer en chaîne)
     * pour que le contrat JSON soit stable.
     *
     * @param int $topAuthorsLimit Nombre maximum d'auteurs dans le classement
     */
    public function getCatalogStats(int $topAuthorsLimit = 5): CatalogStatsDTO
    {
        return new CatalogStatsDTO(
            generatedAt: new \DateTimeImmutable(),
            totalBooks: $this->bookRepository->countBooks(),
            totalCategories: $this->categoryRepository->count([]),
            booksByCategory: array_map(
                static fn (array $row): array => ['category' => (string) $row['category'], 'total' => (int) $row['total']],
                $this->bookRepository->findCategoryDistribution(),
            ),
            topAuthors: array_map(
                static fn (array $row): array => ['author' => (string) $row['author'], 'total' => (int) $row['total']],
                $this->bookRepository->findTopAuthors($topAuthorsLimit),
            ),
        );
    }

    public function getDashboardStats(): DashboardStatsDTO
    {
        $totalBooks = $this->bookRepository->countBooks();
        $reservedBooks = $this->bookRepository->countReservedBooks();
        $unreservedBooks = $this->bookRepository->countUnreservedBooks();
        $totalReservations = $this->bookRepository->countReservation();
        $totalUsers = $this->userRepository->count();
        $totalCategories = $this->categoryRepository->count();
        // TODO : calculer le taux, y compris si $totalBooks vaut 0.
        $reservationRate = $reservedBooks > 0 ? ($reservedBooks / $totalBooks * 100): 0;
        $booksByCategory = $this->bookRepository->countBooksByCategory();$topReservedBooks = $this->bookRepository->findTopReservedBooks();
        //Tableaux normalisés 
        // TODO : récupérer les autres indicateurs et normaliser les tableaux.
        $booksByCategory = array_map(fn($value):array => ["total" => (int) $value["total"], "category" => (string) $value["category"]], $booksByCategory);
        
        $topReservedBooks = array_map(fn($value):array => ["id" => (int) $value["id"], "title" => (string) $value["title"], "total" => (int) $value["total"]], $topReservedBooks);

        // TODO : construire et retourner le DTO (arguments nommés conseillés).
        return new DashboardStatsDTO(
            $totalBooks,
            $reservedBooks,
            $unreservedBooks,
            $totalReservations,
            $totalUsers,
            $totalCategories,
            $reservationRate,
            $booksByCategory,
            $topReservedBooks
        );
    }
}
