<?php

namespace App\Repository;

use App\Entity\Book;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Book>
 */
class BookRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Book::class);
    }

    //    /**
    //     * @return Book[] Returns an array of Book objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('b')
    //            ->andWhere('b.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('b.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Book
    //    {
    //        return $this->createQueryBuilder('b')
    //            ->andWhere('b.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }


    public function findByTitle(string $title): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.title LIKE :title')
            ->setParameter('title', '%' . $title . '%')
            ->orderBy('b.title')
            ->getQuery()
            ->getResult()
        ;
    }

    public function findPublishedAfter(\DateTimeInterface $date): array
    {
        return $this->createQueryBuilder('b')
            ->where('b.publishAt  <= :date')
            ->setParameter('date', $date)
            ->getQuery()
            ->setMaxResults(10)
            ->getResult()
        ;
    }

    public function findByCategory(string $categoryName): array
    {
        return $this->createQueryBuilder('b')
            ->innerJoin('b.categories', 'categories')
            ->where('categories.name = :category')
            ->setParameter('category', $categoryName)
            ->orderBy('b.id')
            ->getQuery()
            ->getResult();
    }


    public function findByCategories(array $categories): array
    {
        return $this->createQueryBuilder('b')
            ->innerJoin('b.categories', 'cats')
            ->where('cats.name IN (:categories)')
            ->setParameter('categories', $categories)
            ->orderBy('b.id')
            ->getQuery()
            ->getResult();
    }

    // Requêtes pour le Dashboard

    public function countBooks(): int
    {
        return (int) $this->createQueryBuilder('b')
            ->select('COUNT(b.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countReservedBooks(): int
    {
        return (int) $this->createQueryBuilder('b')
            ->select('COUNT(DISTINCT b.id)') // TODO : compter les livres distincts
            ->innerJoin('b.users', 'u')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countReservation(): int
    {
        return (int) $this->createQueryBuilder('b')
            ->select('COUNT(b.id)') // TODO : compter les livres distincts
            ->innerJoin('b.users', 'u')
            ->getQuery()
            ->getSingleScalarResult();
    }


    public function countUnreservedBooks(): int
    {
        return (int) $this->createQueryBuilder('b')
            ->select('COUNT (b.id)')
            ->leftJoin('b.users', 'u')
            ->andWhere('u.id IS NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countBooksByCategory(): array
    {
        return $this->createQueryBuilder('b')
            ->select('c.name AS category')
            ->addSelect('COUNT(b.id) AS total')
            ->innerJoin('b.categories', 'c')
            ->groupBy('c.id, c.name')
            ->orderBy('b.id')
            ->getQuery()
            ->getResult();
    }

    /**
     * Répartition des livres par catégorie, de la plus fournie à la moins fournie.
     *
     * Un livre pouvant porter plusieurs catégories, la somme des totaux peut
     * dépasser le nombre de livres. Les catégories sans livre sont absentes.
     *
     * @return list<array{category: string, total: int|string}> Total brut renvoyé par le SGBD, à convertir en int
     */
    public function findCategoryDistribution(): array
    {
        return $this->createQueryBuilder('b')
            ->select('c.name AS category')
            ->addSelect('COUNT(b.id) AS total')
            ->innerJoin('b.categories', 'c')
            ->groupBy('c.id, c.name')
            ->orderBy('total', 'DESC')
            ->addOrderBy('c.name', 'ASC')
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * Auteurs les plus représentés dans le catalogue.
     *
     * Le tri est déterministe (total décroissant puis nom croissant) pour
     * que deux appels successifs renvoient le même rapport.
     *
     * @param int $limit Nombre maximum d'auteurs retournés
     *
     * @return list<array{author: string, total: int|string}> Total brut renvoyé par le SGBD, à convertir en int
     */
    public function findTopAuthors(int $limit = 5): array
    {
        return $this->createQueryBuilder('b')
            ->select('b.author AS author')
            ->addSelect('COUNT(b.id) AS total')
            ->groupBy('b.author')
            ->orderBy('total', 'DESC')
            ->addOrderBy('b.author', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();
    }

    public function findTopReservedBooks(int $limit = 5):array
    {
        return $this->createQueryBuilder('b')
            ->select('b.id, b.title')
            ->addSelect('COUNT (b.id) AS total')
            ->innerJoin('b.users', 'u')
            ->groupBy('b.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getScalarResult();
    }
}
