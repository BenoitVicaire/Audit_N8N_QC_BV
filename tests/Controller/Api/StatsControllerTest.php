<?php

namespace App\Tests\Controller\Api;

use App\DTO\CatalogStatsDTO;
use App\Service\StatisticsService;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class StatsControllerTest extends WebTestCase
{
    private const TOKEN = 'test-token-not-a-secret'; // voir .env.test

    public function testReturnsCatalogStatsWithAValidToken(): void
    {
        $client = static::createClient();
        $this->mockStatistics(topAuthors: 5);

        $client->request('GET', '/api/stats', server: $this->bearer(self::TOKEN));

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertStringContainsString('no-store', $client->getResponse()->headers->get('Cache-Control'));
        $data = json_decode($client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['generatedAt', 'totalBooks', 'totalCategories', 'booksByCategory', 'topAuthors'], array_keys($data));
        self::assertSame(3, $data['totalBooks']);
        self::assertSame([['category' => 'Science', 'total' => 2]], $data['booksByCategory']);
        self::assertSame([['author' => 'Yuval Noah Harari', 'total' => 2]], $data['topAuthors']);
        self::assertNotFalse(\DateTimeImmutable::createFromFormat(\DATE_ATOM, $data['generatedAt']));
    }

    public function testTopAuthorsQueryParameterIsForwardedToTheService(): void
    {
        $client = static::createClient();
        $this->mockStatistics(topAuthors: 10);

        $client->request('GET', '/api/stats?topAuthors=10', server: $this->bearer(self::TOKEN));

        self::assertResponseIsSuccessful();
    }

    public function testRejectsRequestWithoutToken(): void
    {
        $client = static::createClient();
        $this->forbidStatisticsCall();

        $client->request('GET', '/api/stats');

        self::assertResponseStatusCodeSame(401);
    }

    public function testRejectsRequestWithWrongToken(): void
    {
        $client = static::createClient();
        $this->forbidStatisticsCall();

        $client->request('GET', '/api/stats', server: $this->bearer('wrong-token'));

        self::assertResponseStatusCodeSame(401);
    }

    public function testRejectsOutOfRangeTopAuthors(): void
    {
        $client = static::createClient();
        $this->forbidStatisticsCall();

        $client->request('GET', '/api/stats?topAuthors=0', server: $this->bearer(self::TOKEN));

        self::assertResponseStatusCodeSame(404);
    }

    public function testOnlyGetIsAllowed(): void
    {
        $client = static::createClient();
        $this->forbidStatisticsCall();

        $client->request('POST', '/api/stats', server: $this->bearer(self::TOKEN));

        self::assertResponseStatusCodeSame(405);
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['HTTP_AUTHORIZATION' => 'Bearer '.$token];
    }

    private function mockStatistics(int $topAuthors): void
    {
        $stats = $this->createMock(StatisticsService::class);
        $stats->expects(self::once())->method('getCatalogStats')->with($topAuthors)->willReturn(new CatalogStatsDTO(
            generatedAt: new \DateTimeImmutable('2026-12-21T09:00:00+00:00'),
            totalBooks: 3,
            totalCategories: 1,
            booksByCategory: [['category' => 'Science', 'total' => 2]],
            topAuthors: [['author' => 'Yuval Noah Harari', 'total' => 2]],
        ));
        self::getContainer()->set(StatisticsService::class, $stats);
    }

    private function forbidStatisticsCall(): void
    {
        $stats = $this->createMock(StatisticsService::class);
        $stats->expects(self::never())->method('getCatalogStats');
        self::getContainer()->set(StatisticsService::class, $stats);
    }
}
