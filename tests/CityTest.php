<?php

namespace App\Tests;

use ApiPlatform\Test\ApiTestCase;
use App\DataFixtures\CityFixtures;
use App\DataFixtures\CountryFixtures;
use App\DataFixtures\EmployeeFixtures;
use App\Entity\City;
use App\Entity\Country;
use App\Tests\Support\FindsFixtureIds;
use App\Tests\Support\UsesEmployeeToken;
use Doctrine\ORM\EntityManagerInterface;
use Liip\TestFixturesBundle\Services\DatabaseToolCollection;
use Liip\TestFixturesBundle\Services\DatabaseTools\AbstractDatabaseTool;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class CityTest extends ApiTestCase
{
    use FindsFixtureIds;
    use UsesEmployeeToken;

    protected static ?bool $alwaysBootKernel = true;

    private HttpClientInterface $client;
    private EntityManagerInterface $entityManager;

    private AbstractDatabaseTool $databaseTool;

    protected function setUp(): void
    {
        $this->client = $this->createClient();
        $this->entityManager = $this->client->getContainer()->get('doctrine.orm.entity_manager');
        $this->databaseTool = $this->client->getContainer()->get(DatabaseToolCollection::class)->get();
    }

    public function testGetCollection(): void
    {
        $this->databaseTool->loadFixtures([
            EmployeeFixtures::class,
            CountryFixtures::class,
            CityFixtures::class,
        ]);

        $apiToken = $this->getEmployeeApiToken();
        $response = $this->client->request('GET', '/api/cities', [
            'headers' => [
                'x-api-key' => $apiToken,
                'Accept' => 'application/ld+json',
                'Content-Type' => 'application/ld+json',
            ],
        ]);

        $this->assertResponseIsSuccessful();

        $this->assertResponseHeaderSame(
            'content-type',
            'application/ld+json'
        );

        $this->assertJsonContains([
            '@context' => '/api/contexts/City',
            '@id' => '/api/cities',
            '@type' => 'hydra:Collection',
            'hydra:totalItems' => 1,
        ]);

        $this->assertCount(1, $response->toArray()['hydra:member']);
    }

    public function testCreateCitySuccess(): void
    {
        $this->databaseTool->loadFixtures([
            EmployeeFixtures::class,
            CountryFixtures::class,
            CityFixtures::class,
        ]);
        $apiToken = $this->getAdminApiToken();

        $this->client->request('POST', '/api/cities', [
            'headers' => [
                'x-api-key' => $apiToken,
                'Accept' => 'application/ld+json',
                'Content-Type' => 'application/ld+json',
            ],
            'json' => [
                'name' => 'Hamburg',
                'country' => '/api/countries/'.$this->idOf(Country::class, 'Germany'),
            ],
        ]);

        $this->assertResponseStatusCodeSame(201);

        $this->assertResponseHeaderSame(
            'content-type',
            'application/ld+json'
        );

        $this->assertJsonContains([
            'name' => 'Hamburg',
        ]);
    }

    public function testGetCitySuccess(): void
    {
        $this->databaseTool->loadFixtures([
            EmployeeFixtures::class,
            CountryFixtures::class,
            CityFixtures::class,
        ]);
        $apiToken = $this->getEmployeeApiToken();
        $this->client->request('GET', '/api/cities/'.$this->idOf(City::class, 'Berlin'), [
            'headers' => [
                'x-api-key' => $apiToken,
                'Accept' => 'application/ld+json',
                'Content-Type' => 'application/ld+json',
            ],
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonContains([
            '@context' => '/api/contexts/City',
            '@id' => '/api/cities/'.$this->idOf(City::class, 'Berlin'),
            'name' => 'Berlin',
            'country' => [
                '@id' => '/api/countries/'.$this->idOf(Country::class, 'Germany'),
                '@type' => 'Country',
            ],
        ]);
    }

    public function testUpdateCitySuccess(): void
    {
        $this->databaseTool->loadFixtures([
            EmployeeFixtures::class,
            CountryFixtures::class,
            CityFixtures::class,
        ]);
        $apiToken = $this->getAdminApiToken();
        $cityId = $this->idOf(City::class, 'Berlin');
        $countryId = $this->idOf(Country::class, 'Germany');
        $this->client->request('PUT', '/api/cities/'.$cityId, [
            'headers' => [
                'x-api-key' => $apiToken,
                'Accept' => 'application/ld+json',
                'Content-Type' => 'application/ld+json',
            ],
            'json' => [
                'name' => 'Bochum',
                'country' => '/api/countries/'.$countryId,
            ],
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonContains([
            '@id' => '/api/cities/'.$cityId,
            'name' => 'Bochum',
            'country' => [
                '@id' => '/api/countries/'.$countryId,
                '@type' => 'Country',
            ],
        ]);
    }

    public function testCityCanNotBeDeleted(): void
    {
        $this->databaseTool->loadFixtures([
            EmployeeFixtures::class,
            CountryFixtures::class,
            CityFixtures::class,
        ]);
        $apiToken = $this->getEmployeeApiToken();
        $id = $this->idOf(City::class, 'Berlin');

        $this->client->request('DELETE', '/api/cities/'.$id, [
            'headers' => [
                'x-api-key' => $apiToken,
                'Accept' => 'application/ld+json',
            ],
        ]);

        $this->assertResponseStatusCodeSame(405);
        $this->entityManager->clear();
        $this->assertNotNull($this->entityManager->getRepository(City::class)->find($id));
    }

    public function testCreateCityAssignsGermany(): void
    {
        $this->databaseTool->loadFixtures([
            EmployeeFixtures::class,
            CountryFixtures::class,
            CityFixtures::class,
        ]);
        $apiToken = $this->getAdminApiToken();

        $response = $this->client->request('POST', '/api/cities', [
            'headers' => [
                'x-api-key' => $apiToken,
                'Accept' => 'application/ld+json',
                'Content-Type' => 'application/ld+json',
            ],
            'json' => ['name' => 'Hamburg'],
        ]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('/api/countries/'.$this->idOf(Country::class, 'Germany'), $response->toArray()['country']['@id']);
        $this->entityManager->clear();
        $city = $this->entityManager->getRepository(City::class)->findOneBy(['name' => 'Hamburg']);
        $this->assertSame('Germany', $city->getCountry()->getName());
    }

    #[DataProvider('writeOperations')]
    public function testSentCountryIsIgnored(string $method): void
    {
        $this->databaseTool->loadFixtures([
            EmployeeFixtures::class,
            CountryFixtures::class,
            CityFixtures::class,
        ]);
        $france = new Country();
        $france->setName('France');
        $this->entityManager->persist($france);
        $this->entityManager->flush();
        $franceId = $france->getId();
        $path = 'POST' === $method ? '/api/cities' : '/api/cities/'.$this->idOf(City::class, 'Berlin');

        $this->client->request($method, $path, [
            'headers' => [
                'x-api-key' => $this->getAdminApiToken(),
                'Accept' => 'application/ld+json',
                'Content-Type' => 'PATCH' === $method ? 'application/merge-patch+json' : 'application/ld+json',
            ],
            'json' => ['name' => 'Bochum', 'country' => '/api/countries/'.$franceId],
        ]);

        $this->assertResponseIsSuccessful();
        $this->entityManager->clear();
        $city = $this->entityManager->getRepository(City::class)->findOneBy(['name' => 'Bochum']);
        $this->assertSame('Germany', $city->getCountry()->getName());
        $this->assertSame(0, $this->entityManager->getRepository(City::class)->count(['country' => $franceId]));
    }

    /**
     * Only an admin creates and changes cities; an employee only reads them and chooses one (decided on 03.12.2026).
     */
    #[DataProvider('writeOperations')]
    public function testEmployeeCannotWriteCities(string $method): void
    {
        $this->databaseTool->loadFixtures([
            EmployeeFixtures::class,
            CountryFixtures::class,
            CityFixtures::class,
        ]);
        $path = 'POST' === $method ? '/api/cities' : '/api/cities/'.$this->idOf(City::class, 'Berlin');
        $before = $this->cityRows();

        $this->client->request($method, $path, [
            'headers' => [
                'x-api-key' => $this->getEmployeeApiToken(),
                'Accept' => 'application/ld+json',
                'Content-Type' => 'PATCH' === $method ? 'application/merge-patch+json' : 'application/ld+json',
            ],
            'json' => ['name' => 'Bochum'],
        ]);

        $this->assertResponseStatusCodeSame(403);
        $this->assertSame($before, $this->cityRows());
    }

    /**
     * "berlin" and "Berlin" are the same city, so the first letter is always stored in upper case
     * (also for an umlaut; the rest of the name stays as sent).
     */
    #[DataProvider('lowerCaseNames')]
    public function testFirstLetterOfTheNameIsUpperCase(string $method, string $sent, string $stored): void
    {
        $this->databaseTool->loadFixtures([
            EmployeeFixtures::class,
            CountryFixtures::class,
            CityFixtures::class,
        ]);
        $path = 'POST' === $method ? '/api/cities' : '/api/cities/'.$this->idOf(City::class, 'Berlin');

        $response = $this->client->request($method, $path, [
            'headers' => [
                'x-api-key' => $this->getAdminApiToken(),
                'Accept' => 'application/ld+json',
                'Content-Type' => 'PATCH' === $method ? 'application/merge-patch+json' : 'application/ld+json',
            ],
            'json' => ['name' => $sent],
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertSame($stored, $response->toArray()['name']);
        $id = (int) basename($response->toArray()['@id']);
        $this->assertSame([$stored], $this->entityManager->getConnection()->fetchFirstColumn('SELECT name FROM city WHERE id = ?', [$id]));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function lowerCaseNames(): iterable
    {
        yield 'post' => ['POST', 'bochum', 'Bochum'];
        yield 'put' => ['PUT', 'bochum', 'Bochum'];
        yield 'patch' => ['PATCH', 'bochum', 'Bochum'];
        yield 'umlaut' => ['POST', 'überlingen', 'Überlingen'];
        yield 'rest stays as sent' => ['POST', 'frankfurt am Main', 'Frankfurt am Main'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function writeOperations(): iterable
    {
        yield 'post' => ['POST'];
        yield 'put' => ['PUT'];
        yield 'patch' => ['PATCH'];
    }

    public function testCreateCityWithNonStringNameIsRejected(): void
    {
        $this->databaseTool->loadFixtures([
            EmployeeFixtures::class,
            CountryFixtures::class,
            CityFixtures::class,
        ]);
        $apiToken = $this->getAdminApiToken();

        $this->client->request('POST', '/api/cities', [
            'headers' => [
                'x-api-key' => $apiToken,
                'Accept' => 'application/ld+json',
                'Content-Type' => 'application/ld+json',
            ],
            'json' => [
                'name' => 12345,
                'country' => '/api/countries/'.$this->idOf(Country::class, 'Germany'),
            ],
        ]);
        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains([
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'detail' => 'name: This value should be of type string.',
        ]);
    }

    private function getAdminApiToken(): string
    {
        return EmployeeFixtures::tokenFor('admin@example.com');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function cityRows(): array
    {
        return $this->entityManager->getConnection()->fetchAllAssociative('SELECT * FROM city ORDER BY id');
    }
}
