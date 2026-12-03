<?php

namespace App\Tests;

use ApiPlatform\Test\ApiTestCase;
use App\DataFixtures\CityFixtures;
use App\DataFixtures\CountryFixtures;
use App\DataFixtures\CustomerFixtures;
use App\DataFixtures\EmployeeFixtures;
use App\Entity\Address;
use App\Entity\City;
use App\Entity\Customer;
use App\Entity\Employee;
use App\Tests\Support\FindsFixtureIds;
use Doctrine\ORM\EntityManagerInterface;
use Liip\TestFixturesBundle\Services\DatabaseToolCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Text fields accept exactly as many characters as their database column holds.
 * A longer value must be refused by the validation (422), not by MySQL (500).
 */
class LengthValidationTest extends ApiTestCase
{
    use FindsFixtureIds;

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

    #[DataProvider('limitedFields')]
    public function testValueWithTheMaximumLengthIsSaved(string $resource, string $field, int $maximum): void
    {
        $value = self::valueOfLength($field, $maximum);

        $response = $this->post($resource, $field, $value);

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame($value, $response->toArray()[$field]);
    }

    #[DataProvider('limitedFields')]
    public function testValueLongerThanTheMaximumIsRejected(string $resource, string $field, int $maximum): void
    {
        $before = $this->rowCounts();

        $response = $this->post($resource, $field, self::valueOfLength($field, $maximum + 1));

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame([$field], array_column($response->toArray(false)['violations'], 'propertyPath'));
        $this->assertSame($before, $this->rowCounts());
    }

    /**
     * The maximum is the length of the database column.
     *
     * @return array<string, array{string, string, int}>
     */
    public static function limitedFields(): array
    {
        return [
            'address street' => ['addresses', 'street', 100],
            'address streetnumber' => ['addresses', 'streetnumber', 5],
            'customer name' => ['customers', 'name', 255],
            'customer email' => ['customers', 'email', 255],
            'customer phone' => ['customers', 'phone', 20],
            'city name' => ['cities', 'name', 100],
            'employee email' => ['employees', 'email', 180],
        ];
    }

    /**
     * Two byte characters, because the limit counts characters and not bytes.
     * An email address stays valid: only the part before the "@" grows.
     */
    private static function valueOfLength(string $field, int $length): string
    {
        if ('email' === $field) {
            return str_repeat('a', $length - \strlen('@example.com')).'@example.com';
        }

        // Starts with an upper case letter, because a city name is stored with an upper case first letter.
        return 'Ä'.str_repeat('ä', $length - 1);
    }

    private function post(string $resource, string $field, string $value): ResponseInterface
    {
        $body = match ($resource) {
            'addresses' => [
                'street' => 'Hauptstraße',
                'streetnumber' => '1',
                'zipcode' => '10115',
                'city' => '/api/cities/'.$this->idOf(City::class, 'Berlin'),
                'customer' => '/api/customers/'.$this->idOf(Customer::class, 'Dora Müller'),
            ],
            'customers' => ['name' => 'Length', 'email' => 'length@example.com', 'phone' => '123456'],
            'cities' => ['name' => 'Bremen'],
            'employees' => ['email' => 'length@example.com', 'roles' => []],
            default => throw new \InvalidArgumentException(\sprintf('No request body for "%s".', $resource)),
        };

        return $this->client->request('POST', '/api/'.$resource, [
            'headers' => [
                // The admin token, because only an admin may create employees.
                'x-api-key' => EmployeeFixtures::tokenFor('admin@example.com'),
                'Accept' => 'application/ld+json',
                'Content-Type' => 'application/ld+json',
            ],
            'json' => array_merge($body, [$field => $value]),
        ]);
    }

    /**
     * @return array<class-string, int>
     */
    private function rowCounts(): array
    {
        $counts = [];
        foreach ([Address::class, Customer::class, City::class, Employee::class] as $class) {
            $counts[$class] = $this->entityManager->getRepository($class)->count([]);
        }

        return $counts;
    }
}
