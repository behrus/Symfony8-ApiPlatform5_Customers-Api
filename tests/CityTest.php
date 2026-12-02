<?php

namespace App\Tests;

use ApiPlatform\Test\ApiTestCase;
use App\DataFixtures\CityFixtures;
use App\DataFixtures\CountryFixtures;
use App\DataFixtures\EmployeeFixtures;
use App\Entity\City;
use App\Entity\Country;
use App\Entity\Employee;
use App\Tests\Support\FindsFixtureIds;
use Doctrine\ORM\EntityManagerInterface;
use Liip\TestFixturesBundle\Services\DatabaseToolCollection;
use Liip\TestFixturesBundle\Services\DatabaseTools\AbstractDatabaseTool;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class CityTest extends ApiTestCase
{
    use FindsFixtureIds;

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
        $apiToken = $this->getEmployeeApiToken();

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
        $response = $this->client->request('GET', '/api/cities/'.$this->idOf(City::class, 'Berlin'), [
            'headers' => [
                'x-api-key' => $apiToken,
                'Accept' => 'application/ld+json',
                'Content-Type' => 'application/ld+json',
            ],
        ]);

        // dd($response);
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

    private function getEmployeeApiToken(): string
    {
        $employeeRepository = $this->entityManager->getRepository(Employee::class);
        $employee = $employeeRepository->findOneBy(['email' => 'test@example.com']);

        return EmployeeFixtures::tokenFor($employee->getEmail());
    }

    public function testUpdateCitySuccess(): void
    {
        $this->databaseTool->loadFixtures([
            EmployeeFixtures::class,
            CountryFixtures::class,
            CityFixtures::class,
        ]);
        $apiToken = $this->getEmployeeApiToken();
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
        $apiToken = $this->getEmployeeApiToken();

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

    public function testCreateCitytFailed(): void
    {
        $this->databaseTool->loadFixtures([
            EmployeeFixtures::class,
            CountryFixtures::class,
            CityFixtures::class,
        ]);
        $apiToken = $this->getEmployeeApiToken();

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
}
