<?php


namespace App\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;
use App\Service\BookService;
use App\Entity\Book;
Use App\Repository\BookRepository;
use Doctrine\ORM\EntityManagerInterface;

class BookServiceTest extends TestCase
{
    public function testGetBookByIdReturnGoodValue(): void
    {
        // Arrange
        $book = (new Book())->setTitle('Dune');
        $books2 =  (new Book())->setTitle('Alien');

        //Simuler le Book Repository
        $repository = $this->createStub(BookRepository::class);
        //Simuler l'appel de la méthode find -> $book qu'elle doit retourner
        $repository->method('find')->willReturn($book);

        //simuler Entity manage 
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('persist');
        $em->method('flush');


        $bookService = new BookService($repository, $em);


        //Instancier un BookService
        $service = new BookService($repository, $em);

        // Act
        $actual = $service->getBookById(42);

        // Assert
        self::assertSame($book, $actual);
    }
}
