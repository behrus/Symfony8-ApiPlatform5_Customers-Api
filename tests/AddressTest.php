<?php

namespace App\Tests;

use ApiPlatform\Test\ApiTestCase;
use App\DataFixtures\CityFixtures;
use App\DataFixtures\CountryFixtures;
use App\DataFixtures\CustomerFixtures;
use App\DataFixtures\UserFixtures;
use App\Entity\City;
use App\Entity\Customer;
use App\Tests\Support\FindsFixtureIds;
use Doctrine\ORM\EntityManagerInterface;
use Liip\TestFixturesBundle\Services\DatabaseToolCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * PUT, PATCH and DELETE on /api/addresses, the only way to change the addresses of an existing customer.
 *
 * The tests compare whole database tables, so that an unexpected change of another row
 * (a copied customer or city, a lost field, a second deleted address) is noticed.
 */
class AddressTest extends ApiTestCase
{
    use FindsFixtureIds;

    protected static ?bool $alwaysBootKernel = true;

    private HttpClientInterface $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = $this->createClient();
        $this->entityManager = static::getContainer()->get('doctrine')->getManager();
        static::getContainer()->get(DatabaseToolCollection::class)->get()->loadFixtures([
            UserFixtures::class,
            CountryFixtures::class,
            CityFixtures::class,
            CustomerFixtures::class,
        ]);
    }

    public function testPatchChangesOnlyTheGivenField(): void
    {
        $id = $this->addressIdOf('Bernd Schmitt');
        $expected = $this->databaseContent();

        $this->client->request('PATCH', '/api/addresses/'.$id, [
            'headers' => $this->headers('test@example.com') + ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['zipcode' => '54321'],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertJsonContains(['@id' => '/api/addresses/'.$id, 'zipcode' => '54321']);
        $actual = $this->databaseContent();
        $expected['address'][$id]['zipcode'] = '54321';
        $expected['address'][$id]['updated_at'] = $actual['address'][$id]['updated_at'];
        $this->assertSame($expected, $actual);
    }

    public function testPutReplacesTheFieldsOfTheSameAddress(): void
    {
        $id = $this->addressIdOf('Bernd Schmitt');
        $expected = $this->databaseContent();
        $newCityId = $this->idOf(City::class, 'Hamburg');
        $this->assertNotSame($newCityId, $expected['address'][$id]['city_id'], 'The test must change the city.');

        $this->client->request('PUT', '/api/addresses/'.$id, [
            'headers' => $this->headers('test@example.com') + ['Content-Type' => 'application/ld+json'],
            'json' => [
                'street' => 'Neue Straße',
                'streetnumber' => '42',
                'zipcode' => '54321',
                'city' => '/api/cities/'.$newCityId,
                'customer' => '/api/customers/'.$expected['address'][$id]['customer_id'],
            ],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertJsonContains(['@id' => '/api/addresses/'.$id, 'street' => 'Neue Straße']);
        $actual = $this->databaseContent();
        $expected['address'][$id] = array_merge($expected['address'][$id], [
            'street' => 'Neue Straße',
            'streetnumber' => '42',
            'zipcode' => '54321',
            'city_id' => $newCityId,
            'updated_at' => $actual['address'][$id]['updated_at'],
        ]);
        $this->assertSame($expected, $actual);
    }

    public function testPatchWithInvalidZipcodeChangesNothing(): void
    {
        $id = $this->addressIdOf('Bernd Schmitt');
        $before = $this->databaseContent();

        $response = $this->client->request('PATCH', '/api/addresses/'.$id, [
            'headers' => $this->headers('test@example.com') + ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['zipcode' => '1234'],
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(['zipcode'], array_column($response->toArray(false)['violations'], 'propertyPath'));
        $this->assertSame($before, $this->databaseContent());
    }

    /**
     * Uses the admin token: whether a normal user may delete addresses is not decided yet.
     */
    public function testDeleteRemovesOnlyThisAddress(): void
    {
        $id = $this->addressIdOf('Bernd Schmitt');
        $expected = $this->databaseContent();

        $this->client->request('DELETE', '/api/addresses/'.$id, ['headers' => $this->headers('admin@example.com')]);

        $this->assertResponseStatusCodeSame(204);
        unset($expected['address'][$id]);
        $this->assertSame($expected, $this->databaseContent());
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('writesOnAnAddress')]
    public function testAddressOfADeletedCustomerCannotBeChanged(string $method, array $options): void
    {
        $id = $this->addressIdOf('Bernd Schmitt');
        $customer = $this->entityManager->getRepository(Customer::class)->find($this->idOf(Customer::class, 'Bernd Schmitt'));
        $customer->markAsDeleted();
        $this->entityManager->flush();
        $before = $this->databaseContent();
        $options['headers'] = ($options['headers'] ?? []) + $this->headers('admin@example.com');

        $this->client->request($method, '/api/addresses/'.$id, $options);

        $this->assertResponseStatusCodeSame(404);
        $this->assertSame($before, $this->databaseContent());
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function writesOnAnAddress(): array
    {
        return [
            'PATCH' => ['PATCH', [
                'headers' => ['Content-Type' => 'application/merge-patch+json'],
                'json' => ['zipcode' => '54321'],
            ]],
            'DELETE' => ['DELETE', []],
        ];
    }

    /**
     * The first address of a customer. "Bernd Schmitt" has two, so one must stay untouched.
     */
    private function addressIdOf(string $customerName): int
    {
        $addresses = $this->entityManager->getRepository(Customer::class)->find($this->idOf(Customer::class, $customerName))->getAddress();
        $this->assertCount(2, $addresses);

        return $addresses->first()->getId();
    }

    /**
     * All rows of the tables an address request could touch, indexed by id.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function databaseContent(): array
    {
        $content = [];
        foreach (['address', 'customer', 'city', 'country'] as $table) {
            $rows = $this->entityManager->getConnection()
                ->fetchAllAssociative(\sprintf('SELECT * FROM `%s` ORDER BY id', $table));
            $content[$table] = array_column($rows, null, 'id');
        }

        return $content;
    }

    /**
     * @return array<string, string>
     */
    private function headers(string $email): array
    {
        return [
            'x-api-key' => UserFixtures::tokenFor($email),
            'Accept' => 'application/ld+json',
        ];
    }
}
