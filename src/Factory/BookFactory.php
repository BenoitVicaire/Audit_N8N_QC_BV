<?php

namespace App\Factory;

use App\Entity\Book;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** @extends PersistentObjectFactory<Book> */
final class BookFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Book::class;
    }

    protected function defaults(): array
    {
        return [
            'title' => self::faker()->sentence(3),
            'author' => self::faker()->firstName().' '.self::faker()->lastName(),
            'resume' => self::faker()->sentence(10),
            'publishAt' => \DateTimeImmutable::createFromMutable(self::faker()->dateTimeBetween('1900-01-01', '2025-12-31'))
        ];
    }
}