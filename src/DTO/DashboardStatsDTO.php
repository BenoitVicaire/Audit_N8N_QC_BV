<?php

namespace App\DTO;

final readonly class DashboardStatsDTO
{
    public function __construct(
        public ?int $totalBooks = null,
        public ?int $reservedBooks = null,
        public ?int $unreservedBooks = null,
        public ?int $totalReservations = null,
        public ?int $totalUsers = null,
        public ?int $totalCategories = null,
        public ?float $reservationRate = null,
        public ?array $booksByCategory = [],
        public ?array $topReservedBooks = [],
    ) {}
}
