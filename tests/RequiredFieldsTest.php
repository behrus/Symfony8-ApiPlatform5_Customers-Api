<?php

namespace App\Tests;

use ApiPlatform\Test\ApiTestCase;
use App\DataFixtures\CityFixtures;
use App\DataFixtures\CountryFixtures;
use App\DataFixtures\CustomerFixtures;
use App\DataFixtures\EmployeeFixtures;
use App\Entity\City;
use App\Entity\Customer;
use App\Tests\Support\FindsFixtureIds;
use Doctrine\ORM\EntityManagerInterface;
use Liip\TestFixturesBundle\Services\DatabaseToolCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Required fields and formats: a missing or invalid value is refused with 422 on exactly this field,
 * and nothing is saved. Removing a NotBlank or Email constraint turns one of these tests red.
 */
class RequiredFieldsTest extends ApiTestCase
{
    use FindsFixtureIds;

    private const MISSING = '__missing__';

    protected static ?bool $alwaysBootKernel = true;

    private HttpClientInterface $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = $this->createClient();
        $this->entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        static::getContainer()->get(DatabaseToolCollection::class)->get()->loadFixtures([
            EmployeeFixtures::class,
            CountryFixtures::class,
            CityFixtures::class,
            CustomerFixtures::class,
        ]);
    }

    #[DataProvider('invalidOnCreate')]
    public function testCreateWithInvalidFieldIsRejected(string $resource, string $field, mixed $value): void
    {
        $before = $this->tables();
        $body = $this->validBody($resource);
        if (self::MISSING === $value) {
            unset($body[$field]);
        } else {
            $body[$field] = $value;
        }

        $response = $this->request('POST', '/api/'.$resource, $body);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame([$field], $this->violatedFields($response));
        $this->assertSame($before, $this->tables());
    }

    /**
     * @return iterable<string, array{string, string, mixed}>
     */
    public static function invalidOnCreate(): iterable
    {
        yield 'customer without name' => ['customers', 'name', self::MISSING];
        yield 'customer without email' => ['customers', 'email', self::MISSING];
        yield 'customer with empty email' => ['customers', 'email', ''];
        yield 'customer with invalid email' => ['customers', 'email', 'not-an-email'];
        yield 'customer without phone' => ['customers', 'phone', self::MISSING];
        yield 'customer with empty phone' => ['customers', 'phone', ''];

        yield 'address without street' => ['addresses', 'street', self::MISSING];
        yield 'address with empty street' => ['addresses', 'street', ''];
        yield 'address without streetnumber' => ['addresses', 'streetnumber', self::MISSING];
        yield 'address with empty streetnumber' => ['addresses', 'streetnumber', ''];
        yield 'address without zipcode' => ['addresses', 'zipcode', self::MISSING];
        yield 'address with empty zipcode' => ['addresses', 'zipcode', ''];

        yield 'city without name' => ['cities', 'name', self::MISSING];
        yield 'city with empty name' => ['cities', 'name', ''];
    }

    #[DataProvider('invalidOnPatch')]
    public function testPatchWithInvalidValueIsRejectedAndChangesNothing(string $resource, string $field, string $value): void
    {
        $before = $this->tables();

        $response = $this->request('PATCH', '/api/'.$resource.'/'.$this->existingId($resource), [$field => $value]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame([$field], $this->violatedFields($response));
        $this->assertSame($before, $this->tables());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function invalidOnPatch(): iterable
    {
        yield 'customer with empty name' => ['customers', 'name', ''];
        yield 'customer with invalid email' => ['customers', 'email', 'not-an-email'];
        yield 'customer with empty phone' => ['customers', 'phone', ''];

        yield 'address with empty street' => ['addresses', 'street', ''];
        yield 'address with empty streetnumber' => ['addresses', 'streetnumber', ''];
        yield 'address with empty zipcode' => ['addresses', 'zipcode', ''];

        yield 'city with empty name' => ['cities', 'name', ''];
    }

    /**
     * @return array<string, mixed>
     */
    private function validBody(string $resource): array
    {
        return match ($resource) {
            'customers' => ['name' => 'Required Fields', 'email' => 'required@example.com', 'phone' => '123456'],
            'addresses' => [
                'street' => 'Hauptstraße',
                'streetnumber' => '1',
                'zipcode' => '10115',
                'city' => '/api/cities/'.$this->idOf(City::class, 'Berlin'),
                'customer' => '/api/customers/'.$this->idOf(Customer::class, 'Anna Schmidt'),
            ],
            'cities' => ['name' => 'Bremen'],
            default => throw new \InvalidArgumentException(\sprintf('No body for "%s".', $resource)),
        };
    }

    private function existingId(string $resource): int
    {
        $table = ['customers' => 'customer', 'addresses' => 'address', 'cities' => 'city'][$resource];

        return (int) $this->entityManager->getConnection()->fetchOne('SELECT id FROM '.$table.' ORDER BY id LIMIT 1');
    }

    /**
     * @param array<string, mixed> $body
     */
    private function request(string $method, string $path, array $body): ResponseInterface
    {
        return $this->client->request($method, $path, [
            'headers' => [
                // Only an admin may write cities; customers and addresses are written as a normal employee.
                'x-api-key' => EmployeeFixtures::tokenFor(str_starts_with($path, '/api/cities') ? 'admin@example.com' : 'test@example.com'),
                'Accept' => 'application/ld+json',
                'Content-Type' => 'PATCH' === $method ? 'application/merge-patch+json' : 'application/ld+json',
            ],
            'json' => $body,
        ]);
    }

    /**
     * One entry per field: a value can break several rules (an empty zipcode is blank and no 5 digits).
     *
     * @return list<string>
     */
    private function violatedFields(ResponseInterface $response): array
    {
        return array_values(array_unique(array_column($response->toArray(false)['violations'] ?? [], 'propertyPath')));
    }

    /**
     * Read with SQL, so that a change to any row is noticed.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function tables(): array
    {
        $tables = [];
        foreach (['customer', 'address', 'city', 'country'] as $table) {
            $tables[$table] = $this->entityManager->getConnection()->fetchAllAssociative('SELECT * FROM '.$table.' ORDER BY id');
        }

        return $tables;
    }
}
