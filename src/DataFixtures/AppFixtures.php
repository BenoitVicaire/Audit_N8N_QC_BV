<?php

namespace App\DataFixtures;

use App\DataFixtures\Faker\CategoryProvider;
use App\Factory\BookFactory;
use App\Factory\CategoryFactory;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

final class AppFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        $categories = [];
        foreach (CategoryProvider::GENRES as $genre) {
            $categories[$genre] = CategoryFactory::createOne(['name' => $genre]);
        }

        // Les dates utilisent le 1er janvier comme convention de représentation
        // de l'année de publication, et non comme date historique exacte.
        $catalog = [
            ['Fondation', 'Isaac Asimov', 1951, ['Science Fiction', 'Classique']],
            ['Fondation et Empire', 'Isaac Asimov', 1952, ['Science Fiction']],
            ['Seconde Fondation', 'Isaac Asimov', 1953, ['Science Fiction']],
            ['Les Robots', 'Isaac Asimov', 1950, ['Science Fiction']],
            ['Les Cavernes d’acier', 'Isaac Asimov', 1954, ['Science Fiction', 'Polar']],
            ['Dune', 'Frank Herbert', 1965, ['Science Fiction', 'Classique']],
            ['Le Messie de Dune', 'Frank Herbert', 1969, ['Science Fiction']],
            ['Les Enfants de Dune', 'Frank Herbert', 1976, ['Science Fiction']],
            ['1984', 'George Orwell', 1949, ['Science Fiction', 'Classique']],
            ['La Ferme des animaux', 'George Orwell', 1945, ['Roman', 'Classique']],
            ['Fahrenheit 451', 'Ray Bradbury', 1953, ['Science Fiction', 'Classique']],
            ['Chroniques martiennes', 'Ray Bradbury', 1950, ['Science Fiction']],
            ['Le Meilleur des mondes', 'Aldous Huxley', 1932, ['Science Fiction', 'Classique']],
            ['Frankenstein', 'Mary Shelley', 1818, ['Fantastique', 'Classique']],
            ['Dracula', 'Bram Stoker', 1897, ['Fantastique', 'Classique']],
            ['Le Hobbit', 'J. R. R. Tolkien', 1937, ['Fantastique']],
            ['La Communauté de l’anneau', 'J. R. R. Tolkien', 1954, ['Fantastique']],
            ['Les Deux Tours', 'J. R. R. Tolkien', 1954, ['Fantastique']],
            ['Le Retour du roi', 'J. R. R. Tolkien', 1955, ['Fantastique']],
            ['Carrie', 'Stephen King', 1974, ['Fantastique', 'Thriller']],
            ['Shining', 'Stephen King', 1977, ['Fantastique', 'Thriller']],
            ['Ça', 'Stephen King', 1986, ['Fantastique', 'Thriller']],
            ['22/11/63', 'Stephen King', 2011, ['Science Fiction', 'Roman historique']],
            ['Docteur Sleep', 'Stephen King', 2013, ['Fantastique', 'Thriller']],
            ['Mr Mercedes', 'Stephen King', 2014, ['Polar', 'Thriller']],
            ['L’Institut', 'Stephen King', 2019, ['Science Fiction', 'Thriller']],
            ['Holly', 'Stephen King', 2023, ['Polar', 'Thriller']],
            ['Les Misérables', 'Victor Hugo', 1862, ['Roman historique', 'Classique']],
            ['Notre-Dame de Paris', 'Victor Hugo', 1831, ['Roman historique', 'Classique']],
            ['Les Travailleurs de la mer', 'Victor Hugo', 1866, ['Roman', 'Classique']],
            ['Le Comte de Monte-Cristo', 'Alexandre Dumas', 1844, ['Roman historique', 'Classique']],
            ['Les Trois Mousquetaires', 'Alexandre Dumas', 1844, ['Roman historique', 'Classique']],
            ['Le Rouge et le Noir', 'Stendhal', 1830, ['Roman', 'Classique']],
            ['Madame Bovary', 'Gustave Flaubert', 1857, ['Roman', 'Classique']],
            ['Germinal', 'Émile Zola', 1885, ['Roman', 'Classique']],
            ['L’Étranger', 'Albert Camus', 1942, ['Roman', 'Classique']],
            ['La Peste', 'Albert Camus', 1947, ['Roman', 'Classique']],
            ['Le Mythe de Sisyphe', 'Albert Camus', 1942, ['Essai']],
            ['Le Petit Prince', 'Antoine de Saint-Exupéry', 1943, ['Contes', 'Classique']],
            ['Terre des hommes', 'Antoine de Saint-Exupéry', 1939, ['Biographique']],
            ['Le Crime de l’Orient-Express', 'Agatha Christie', 1934, ['Polar']],
            ['Mort sur le Nil', 'Agatha Christie', 1937, ['Polar']],
            ['Ils étaient dix', 'Agatha Christie', 1939, ['Polar']],
            ['Une étude en rouge', 'Arthur Conan Doyle', 1887, ['Polar']],
            ['Le Chien des Baskerville', 'Arthur Conan Doyle', 1902, ['Polar']],
            ['Une brève histoire du temps', 'Stephen Hawking', 1988, ['Science', 'Essai']],
            ['L’Univers dans une coquille de noix', 'Stephen Hawking', 2001, ['Science']],
            ['Cosmos', 'Carl Sagan', 1980, ['Science']],
            ['Sapiens', 'Yuval Noah Harari', 2011, ['Science', 'Essai']],
            ['Homo Deus', 'Yuval Noah Harari', 2015, ['Science', 'Essai']],
        ];

        foreach ($catalog as [$title, $author, $year, $genres]) {
            BookFactory::createOne([
                'title' => $title,
                'author' => $author,
                'resume' => sprintf('Ouvrage de %s, publié en %d.', $author, $year),
                'publishAt' => new \DateTimeImmutable(sprintf('%04d-01-01', $year)),
                'categories' => array_map(static fn (string $genre) => $categories[$genre], $genres),
                'cover' => null,
                'users' => []
            ]);
        }
    }
}