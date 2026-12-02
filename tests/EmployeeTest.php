<?php

namespace App\Tests;

use ApiPlatform\Test\ApiTestCase;
use App\DataFixtures\EmployeeFixtures;
use App\Entity\Employee;
use Doctrine\ORM\EntityManagerInterface;
use Liip\TestFixturesBundle\Services\DatabaseToolCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class EmployeeTest extends ApiTestCase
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

    public function testGetCollectionIsForbiddenForNormalEmployee(): void
    {
        $this->client->request('GET', '/api/employees', [
            'headers' => $this->headers('test@example.com'),
        ]);

        $this->assertResponseStatusCodeSame(403);
    }

    public function testGetCollectionHidesSensitiveFieldsFromAdmin(): void
    {
        $response = $this->client->request('GET', '/api/employees', [
            'headers' => $this->headers('admin@example.com'),
        ]);

        $this->assertResponseIsSuccessful();

        $members = $response->toArray()['hydra:member'];
        $this->assertCount(2, $members);
        foreach ($members as $member) {
            $this->assertArrayHasKey('email', $member);
            $this->assertArrayNotHasKey('password', $member);
            $this->assertArrayNotHasKey('apiTokens', $member);
        }
    }

    public function testCreateEmployeeDoesNotReturnPassword(): void
    {
        $response = $this->client->request('POST', '/api/employees', [
            'headers' => $this->headers('admin@example.com'),
            'json' => [
                'email' => 'new@example.com',
                'password' => 'plain-text-secret',
            ],
        ]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertArrayNotHasKey('password', $response->toArray());
    }

    public function testCreateEmployeeSetsTimestamps(): void
    {
        $this->client->request('POST', '/api/employees', [
            'headers' => $this->headers('admin@example.com'),
            'json' => ['email' => 'stamped@example.com'],
        ]);
        $this->assertResponseStatusCodeSame(201);

        $this->entityManager->clear();
        $employee = $this->entityManager->getRepository(Employee::class)->findOneBy(['email' => 'stamped@example.com']);
        $this->assertNotNull($employee->getCreatedAt());
        $this->assertNotNull($employee->getUpdatedAt());
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('invalidEmployees')]
    public function testCreateInvalidEmployeeIsRejected(array $body, string $propertyPath): void
    {
        $before = $this->employeeRows();

        $response = $this->client->request('POST', '/api/employees', [
            'headers' => $this->headers('admin@example.com'),
            'json' => $body,
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame([$propertyPath], array_column($response->toArray(false)['violations'] ?? [], 'propertyPath'));
        $this->assertSame($before, $this->employeeRows());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidEmployees(): iterable
    {
        $email = 'invalid@example.com';

        yield 'missing email' => [['roles' => []], 'email'];
        yield 'empty email' => [['email' => ''], 'email'];
        yield 'not an email address' => [['email' => 'not-an-email'], 'email'];
        yield 'email of another employee' => [['email' => 'test@example.com'], 'email'];
        yield 'email of another employee in other case' => [['email' => 'TEST@Example.com'], 'email'];
        yield 'unknown role' => [['email' => $email, 'roles' => ['ROLE_ADMNI']], 'roles[0]'];
        yield 'number as role' => [['email' => $email, 'roles' => [5]], 'roles[0]'];
        yield 'object as role' => [['email' => $email, 'roles' => [['a' => 'b']]], 'roles[0]'];
        yield 'roles with keys' => [['email' => $email, 'roles' => ['x' => 'ROLE_ADMIN']], 'roles'];
        yield 'same role twice' => [['email' => $email, 'roles' => ['ROLE_ADMIN', 'ROLE_ADMIN']], 'roles'];
    }

    public function testPatchToTheEmailOfAnotherEmployeeIsRejected(): void
    {
        $id = $this->idOfEmployee('test@example.com');
        $before = $this->employeeRows();

        $response = $this->patch($id, ['email' => 'admin@example.com']);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(['email'], array_column($response->toArray(false)['violations'] ?? [], 'propertyPath'));
        $this->assertSame($before, $this->employeeRows());
    }

    public function testPatchWithTheUnchangedEmailIsAccepted(): void
    {
        $this->patch($this->idOfEmployee('test@example.com'), ['email' => 'test@example.com']);

        $this->assertResponseStatusCodeSame(200);
    }

    public function testCreateEmployeeWithBothRoles(): void
    {
        $response = $this->client->request('POST', '/api/employees', [
            'headers' => $this->headers('admin@example.com'),
            'json' => ['email' => 'second-admin@example.com', 'roles' => ['ROLE_ADMIN', 'ROLE_EMPLOYEE']],
        ]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame(['ROLE_ADMIN', 'ROLE_EMPLOYEE'], $response->toArray()['roles']);
    }

    private function idOfEmployee(string $email): int
    {
        return $this->entityManager->getRepository(Employee::class)->findOneBy(['email' => $email])->getId();
    }

    /**
     * @param array<string, mixed> $body
     */
    private function patch(int $id, array $body): ResponseInterface
    {
        return $this->client->request('PATCH', '/api/employees/'.$id, [
            'headers' => array_merge($this->headers('admin@example.com'), ['Content-Type' => 'application/merge-patch+json']),
            'json' => $body,
        ]);
    }

    /**
     * Read with SQL, so that rows with broken roles cannot be hidden by the entity.
     *
     * @return list<array<string, mixed>>
     */
    private function employeeRows(): array
    {
        return $this->entityManager->getConnection()->fetchAllAssociative('SELECT * FROM `employee` ORDER BY id');
    }

    /**
     * @return array<string, string>
     */
    private function headers(string $email): array
    {
        $employee = $this->entityManager->getRepository(Employee::class)->findOneBy(['email' => $email]);

        return [
            'x-api-key' => EmployeeFixtures::tokenFor($employee->getEmail()),
            'Accept' => 'application/ld+json',
            'Content-Type' => 'application/ld+json',
        ];
    }
}
