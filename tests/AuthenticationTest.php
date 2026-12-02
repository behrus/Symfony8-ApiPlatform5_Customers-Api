<?php

namespace App\Tests;

use ApiPlatform\Test\ApiTestCase;
use App\DataFixtures\CityFixtures;
use App\DataFixtures\CountryFixtures;
use App\DataFixtures\CustomerFixtures;
use App\DataFixtures\EmployeeFixtures;
use App\Entity\Address;
use App\Entity\ApiToken;
use App\Entity\City;
use App\Entity\Country;
use App\Entity\Customer;
use App\Entity\Employee;
use Doctrine\ORM\EntityManagerInterface;
use Liip\TestFixturesBundle\Services\DatabaseToolCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Every API operation refuses a request without the x-api-key header.
 *
 * access_control is empty, so only the "security" setting of the resources protects the data.
 * Each operation is listed, because an operation can override the setting of its resource.
 */
class AuthenticationTest extends ApiTestCase
{
    protected static ?bool $alwaysBootKernel = true;

    private const ENTITIES = [
        'customer' => Customer::class,
        'address' => Address::class,
        'city' => City::class,
        'country' => Country::class,
        'employee' => Employee::class,
        'api_token' => ApiToken::class,
    ];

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

    /**
     * Placeholders like {city} are replaced by the id of an existing row, so that every operation,
     * including a check on the object (voter), runs against an existing item. The bodies are meant
     * to be valid, so that a write is not refused for another reason than the missing token.
     *
     * @return iterable<string, array{0: string, 1: string, 2?: array<string, mixed>}>
     */
    public static function operations(): iterable
    {
        $customer = ['name' => 'Changed', 'email' => 'changed@example.com', 'phone' => '0309999999'];
        $address = [
            'street' => 'Changed',
            'streetnumber' => '2',
            'zipcode' => '54321',
            'city' => '/api/cities/{city}',
            'customer' => '/api/customers/{customer}',
        ];
        $city = ['name' => 'Changed'];
        $employee = ['email' => 'changed@example.com', 'roles' => ['ROLE_ADMIN']];

        $operations = [
            ['GET', '/api/customers'],
            ['GET', '/api/customers/{customer}'],
            ['POST', '/api/customers', $customer],
            ['PUT', '/api/customers/{customer}', $customer],
            ['PATCH', '/api/customers/{customer}', $customer],
            ['DELETE', '/api/customers/{customer}'],

            ['GET', '/api/addresses'],
            ['GET', '/api/addresses/{address}'],
            ['POST', '/api/addresses', $address],
            ['PUT', '/api/addresses/{address}', $address],
            ['PATCH', '/api/addresses/{address}', $address],
            ['DELETE', '/api/addresses/{address}'],

            ['GET', '/api/cities'],
            ['GET', '/api/cities/{city}'],
            ['POST', '/api/cities', $city],
            ['PUT', '/api/cities/{city}', $city],
            ['PATCH', '/api/cities/{city}', $city],

            ['GET', '/api/countries'],
            ['GET', '/api/countries/{country}'],

            ['GET', '/api/employees'],
            ['GET', '/api/employees/{employee}'],
            ['POST', '/api/employees', $employee],
            ['PATCH', '/api/employees/{employee}', $employee],
            ['DELETE', '/api/employees/{employee}'],

            ['GET', '/api/api_tokens'],
            ['GET', '/api/api_tokens/{api_token}'],
            ['DELETE', '/api/api_tokens/{api_token}'],
        ];

        foreach ($operations as $operation) {
            yield $operation[0].' '.$operation[1] => $operation;
        }
    }

    /**
     * @param array<string, mixed>|null $body
     */
    #[DataProvider('operations')]
    public function testRequestWithoutTokenIsRejected(string $method, string $uri, ?array $body = null): void
    {
        $replacements = $this->idPlaceholders();
        $options = ['headers' => ['Accept' => 'application/ld+json']];
        if (null !== $body) {
            $options['headers']['Content-Type'] = 'PATCH' === $method ? 'application/merge-patch+json' : 'application/ld+json';
            $options['json'] = array_map(
                static fn (mixed $value): mixed => \is_string($value) ? strtr($value, $replacements) : $value,
                $body,
            );
        }
        $before = $this->databaseContent();

        $this->client->request($method, strtr($uri, $replacements), $options);

        $this->assertResponseStatusCodeSame(401);
        $this->assertSame($before, $this->databaseContent());
    }

    /**
     * @return array<string, string>
     */
    private function idPlaceholders(): array
    {
        $placeholders = [];
        foreach (self::ENTITIES as $name => $class) {
            $entity = $this->entityManager->getRepository($class)->findOneBy([], ['id' => 'ASC']);
            $this->assertNotNull($entity, \sprintf('The fixtures contain no %s.', $name));
            $placeholders['{'.$name.'}'] = (string) $entity->getId();
        }

        return $placeholders;
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function databaseContent(): array
    {
        $content = [];
        foreach (array_keys(self::ENTITIES) as $table) {
            $content[$table] = $this->entityManager->getConnection()
                ->fetchAllAssociative(\sprintf('SELECT * FROM `%s` ORDER BY id', $table));
        }

        return $content;
    }
}
