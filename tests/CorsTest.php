<?php

namespace App\Tests;

use ApiPlatform\Test\ApiTestCase;
use App\DataFixtures\EmployeeFixtures;
use Liip\TestFixturesBundle\Services\DatabaseToolCollection;

/**
 * A browser asks with a preflight (OPTIONS) whether a page of another origin may send a request.
 * The allowed origins come from CORS_ALLOW_ORIGIN (localhost and 127.0.0.1).
 */
class CorsTest extends ApiTestCase
{
    protected static ?bool $alwaysBootKernel = true;

    public function testAllowedOriginMaySendTheApiKeyHeader(): void
    {
        $response = self::createClient()->request('OPTIONS', '/api/customers', $this->preflightFrom('http://localhost:3000'));

        $this->assertResponseIsSuccessful();
        $headers = $response->getHeaders();
        $this->assertSame(['http://localhost:3000'], $headers['access-control-allow-origin']);
        $this->assertContains('x-api-key', explode(', ', $headers['access-control-allow-headers'][0]));
    }

    public function testForeignOriginIsNotAllowed(): void
    {
        $response = self::createClient()->request('OPTIONS', '/api/customers', $this->preflightFrom('https://example.org'));

        $this->assertArrayNotHasKey('access-control-allow-origin', $response->getHeaders(false));
    }

    public function testResponseVariesByTheApiKey(): void
    {
        $client = self::createClient();
        static::getContainer()->get(DatabaseToolCollection::class)->get()->loadFixtures([EmployeeFixtures::class]);

        $response = $client->request('GET', '/api/countries', [
            'headers' => ['x-api-key' => EmployeeFixtures::API_TOKEN, 'Accept' => 'application/ld+json'],
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertContains('x-api-key', array_map('strtolower', $response->getHeaders()['vary']));
    }

    /**
     * @return array{headers: array<string, string>}
     */
    private function preflightFrom(string $origin): array
    {
        return ['headers' => [
            'Origin' => $origin,
            'Access-Control-Request-Method' => 'GET',
            'Access-Control-Request-Headers' => 'x-api-key',
        ]];
    }
}
