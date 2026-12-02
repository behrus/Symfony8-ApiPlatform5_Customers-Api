<?php

namespace App\Tests;

use ApiPlatform\Test\ApiTestCase;
use App\DataFixtures\EmployeeFixtures;
use App\Entity\ApiToken;
use Doctrine\ORM\EntityManagerInterface;
use Liip\TestFixturesBundle\Services\DatabaseToolCollection;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class ApiTokenTest extends ApiTestCase
{
    protected static ?bool $alwaysBootKernel = true;

    private HttpClientInterface $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = $this->createClient();
        $this->entityManager = $this->client->getContainer()->get('doctrine.orm.entity_manager');
        $this->client->getContainer()->get(DatabaseToolCollection::class)->get()->loadFixtures([
            EmployeeFixtures::class,
        ]);
    }

    public function testStoredValueIsTheHashOfTheDemoToken(): void
    {
        $apiToken = $this->entityManager->getRepository(ApiToken::class)->findOneBy([]);

        $this->assertSame(64, strlen($apiToken->getTokenHash()));
        $this->assertNotSame(EmployeeFixtures::API_TOKEN, $apiToken->getTokenHash());
        $this->assertNotSame(EmployeeFixtures::ADMIN_API_TOKEN, $apiToken->getTokenHash());
    }

    public function testInvalidTokenIsRejected(): void
    {
        $this->client->request('GET', '/api/countries', [
            'headers' => ['x-api-key' => 'not-a-token'],
        ]);

        $this->assertResponseStatusCodeSame(401);
    }

    public function testTheHashItselfIsNotAValidToken(): void
    {
        $hash = ApiToken::hash(EmployeeFixtures::API_TOKEN);

        $this->client->request('GET', '/api/countries', [
            'headers' => ['x-api-key' => $hash],
        ]);

        $this->assertResponseStatusCodeSame(401);
    }

    public function testGetCollectionIsForbiddenForNormalEmployee(): void
    {
        $this->client->request('GET', '/api/api_tokens', [
            'headers' => $this->headers('test@example.com'),
        ]);

        $this->assertResponseStatusCodeSame(403);
    }

    public function testGetCollectionNeverReturnsTokenOrHash(): void
    {
        $response = $this->client->request('GET', '/api/api_tokens', [
            'headers' => $this->headers('admin@example.com'),
        ]);

        $this->assertResponseIsSuccessful();
        $members = $response->toArray()['hydra:member'];
        $this->assertNotEmpty($members);
        foreach ($members as $member) {
            $this->assertArrayNotHasKey('token', $member);
            $this->assertArrayNotHasKey('tokenHash', $member);
        }
        $body = $response->getContent();
        $this->assertStringNotContainsString(EmployeeFixtures::API_TOKEN, $body);
        $this->assertStringNotContainsString(ApiToken::hash(EmployeeFixtures::API_TOKEN), $body);
    }

    public function testTokensCannotBeCreatedThroughTheApi(): void
    {
        $this->client->request('POST', '/api/api_tokens', [
            'headers' => $this->headers('admin@example.com') + ['Content-Type' => 'application/ld+json'],
            'json' => ['token' => 'chosen-by-the-client'],
        ]);

        $this->assertResponseStatusCodeSame(405);
    }

    public function testAdminCanDeleteATokenAndItStopsWorking(): void
    {
        $apiToken = $this->entityManager->getRepository(ApiToken::class)->findOneBy(['tokenHash' => ApiToken::hash(EmployeeFixtures::API_TOKEN)]);

        $this->client->request('DELETE', '/api/api_tokens/'.$apiToken->getId(), [
            'headers' => $this->headers('admin@example.com'),
        ]);
        $this->assertResponseStatusCodeSame(204);

        $this->client->request('GET', '/api/countries', [
            'headers' => $this->headers('test@example.com'),
        ]);
        $this->assertResponseStatusCodeSame(401);
    }

    public function testNoSessionCookieIsSet(): void
    {
        $response = $this->client->request('GET', '/api/countries', [
            'headers' => $this->headers('test@example.com'),
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertArrayNotHasKey('set-cookie', $response->getHeaders());
    }

    public function testEarlierRequestDoesNotAuthenticateTheNextOne(): void
    {
        $this->client->request('GET', '/api/countries', [
            'headers' => $this->headers('test@example.com'),
        ]);
        $this->assertResponseIsSuccessful();

        // Revoked without a second request: an admin request would replace the client's cookies.
        $apiToken = $this->entityManager->getRepository(ApiToken::class)->findOneBy(['tokenHash' => ApiToken::hash(EmployeeFixtures::API_TOKEN)]);
        $this->entityManager->remove($apiToken);
        $this->entityManager->flush();

        // No x-api-key header: only what the client kept from the first request.
        $this->client->request('GET', '/api/countries', [
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        $this->assertResponseStatusCodeSame(401);
    }

    /**
     * @return array<string, string>
     */
    private function headers(string $email): array
    {
        return [
            'x-api-key' => EmployeeFixtures::tokenFor($email),
            'Accept' => 'application/ld+json',
        ];
    }
}
