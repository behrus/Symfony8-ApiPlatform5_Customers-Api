<?php

namespace App\Tests;

use ApiPlatform\Test\ApiTestCase;
use App\DataFixtures\EmployeeFixtures;
use App\Entity\Employee;
use Doctrine\ORM\EntityManagerInterface;
use Liip\TestFixturesBundle\Services\DatabaseToolCollection;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * An employee who leaves is deactivated first (PATCH active=false); only a deactivated employee can be deleted for real.
 * An employee remembers the admin who created him (created_by); the client cannot choose it.
 */
class EmployeeLifecycleTest extends ApiTestCase
{
    protected static ?bool $alwaysBootKernel = true;

    private HttpClientInterface $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = $this->createClient();
        $this->entityManager = $this->client->getContainer()->get('doctrine.orm.entity_manager');
        $this->client->getContainer()->get(DatabaseToolCollection::class)->get()->loadFixtures([EmployeeFixtures::class]);
    }

    public function testNewEmployeeIsActiveAndRemembersTheAdminWhoCreatedIt(): void
    {
        $response = $this->client->request('POST', '/api/employees', [
            'headers' => $this->headers('admin@example.com'),
            'json' => ['email' => 'new@example.com'],
        ]);

        $this->assertResponseStatusCodeSame(201);
        $data = $response->toArray();
        $this->assertTrue($data['active']);
        $this->assertSame('/api/employees/'.$this->idOf('admin@example.com'), $data['createdBy']);
        $this->assertSame($this->idOf('admin@example.com'), $this->column('new@example.com', 'created_by_id'));
        $this->assertNull($this->column('new@example.com', 'deactivated_at'));
    }

    public function testClientCannotChooseCreatedBy(): void
    {
        $this->client->request('POST', '/api/employees', [
            'headers' => $this->headers('admin@example.com'),
            'json' => ['email' => 'new@example.com', 'createdBy' => '/api/employees/'.$this->idOf('test@example.com')],
        ]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame($this->idOf('admin@example.com'), $this->column('new@example.com', 'created_by_id'));
    }

    public function testPatchDoesNotChangeCreatedBy(): void
    {
        $this->client->request('POST', '/api/employees', [
            'headers' => $this->headers('admin@example.com'),
            'json' => ['email' => 'new@example.com'],
        ]);

        $this->patch($this->idOf('new@example.com'), ['createdBy' => '/api/employees/'.$this->idOf('test@example.com')]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame($this->idOf('admin@example.com'), $this->column('new@example.com', 'created_by_id'));
    }

    public function testEmployeesFromTheFixturesHaveNoCreator(): void
    {
        $this->assertNull($this->column('admin@example.com', 'created_by_id'));
        $this->assertNull($this->column('test@example.com', 'created_by_id'));
    }

    public function testAdminCanDeactivateAnEmployee(): void
    {
        $id = $this->idOf('test@example.com');

        $response = $this->patch($id, ['active' => false]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertFalse($response->toArray()['active']);
        $this->assertNotNull($this->column('test@example.com', 'deactivated_at'));
        $item = $this->client->request('GET', '/api/employees/'.$id, ['headers' => $this->headers('admin@example.com')])->toArray();
        $this->assertFalse($item['active'], 'The admin still sees a deactivated employee.');
    }

    public function testDeactivatedEmployeeCannotUseTheApi(): void
    {
        $this->client->request('GET', '/api/countries', ['headers' => $this->headers('test@example.com')]);
        $this->assertResponseIsSuccessful();

        $this->patch($this->idOf('test@example.com'), ['active' => false]);
        $response = $this->client->request('GET', '/api/countries', ['headers' => $this->headers('test@example.com')]);

        $this->assertResponseStatusCodeSame(401);
        $this->assertStringContainsString('deactivated', $response->getContent(false));
    }

    public function testActivatingAgainRestoresTheAccess(): void
    {
        $id = $this->idOf('test@example.com');
        $this->patch($id, ['active' => false]);

        $this->patch($id, ['active' => true]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertNull($this->column('test@example.com', 'deactivated_at'));
        $this->client->request('GET', '/api/countries', ['headers' => $this->headers('test@example.com')]);
        $this->assertResponseIsSuccessful();
    }

    public function testDeleteOfAnActiveEmployeeIsRefused(): void
    {
        $id = $this->idOf('test@example.com');

        $this->client->request('DELETE', '/api/employees/'.$id, ['headers' => $this->headers('admin@example.com')]);

        $this->assertResponseStatusCodeSame(409);
        $this->assertSame($id, $this->idOf('test@example.com'), 'The row stays.');
        $this->client->request('GET', '/api/countries', ['headers' => $this->headers('test@example.com')]);
        $this->assertResponseIsSuccessful();
    }

    public function testDeactivatedEmployeeCanBeDeletedForRealWithHisTokens(): void
    {
        $id = $this->idOf('test@example.com');
        $this->patch($id, ['active' => false]);

        $this->client->request('DELETE', '/api/employees/'.$id, ['headers' => $this->headers('admin@example.com')]);

        $this->assertResponseStatusCodeSame(204);
        $this->assertNull($this->entityManager->getConnection()->fetchOne('SELECT id FROM employee WHERE email = ?', ['test@example.com']) ?: null);
        $this->assertSame(1, (int) $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM api_token'), 'Only the token of the admin is left.');
    }

    public function testEmailOfADeactivatedEmployeeStaysTaken(): void
    {
        $this->patch($this->idOf('test@example.com'), ['active' => false]);

        $this->client->request('POST', '/api/employees', [
            'headers' => $this->headers('admin@example.com'),
            'json' => ['email' => 'test@example.com'],
        ]);

        $this->assertResponseStatusCodeSame(422);
    }

    public function testDeletingTheCreatorKeepsTheEmployeesHeCreated(): void
    {
        $creator = $this->entityManager->getRepository(Employee::class)->findOneBy(['email' => 'test@example.com']);
        $created = new Employee();
        $created->setEmail('created-by-test@example.com');
        $created->setCreatedBy($creator);
        $this->entityManager->persist($created);
        $this->entityManager->flush();
        $this->assertSame($creator->getId(), $this->column('created-by-test@example.com', 'created_by_id'));
        $creatorId = $creator->getId();
        $this->patch($creatorId, ['active' => false]);

        $this->client->request('DELETE', '/api/employees/'.$creatorId, ['headers' => $this->headers('admin@example.com')]);

        $this->assertResponseStatusCodeSame(204);
        $this->assertNotFalse($this->entityManager->getConnection()->fetchOne('SELECT id FROM employee WHERE email = ?', ['created-by-test@example.com']), 'The created employee stays.');
        $this->assertNull($this->column('created-by-test@example.com', 'created_by_id'), 'The link to the deleted creator is set to NULL.');
    }

    private function idOf(string $email): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne('SELECT id FROM employee WHERE email = ?', [$email]);
    }

    private function column(string $email, string $column): mixed
    {
        $value = $this->entityManager->getConnection()->fetchOne('SELECT '.$column.' FROM employee WHERE email = ?', [$email]);

        return false === $value || null === $value ? null : (str_ends_with($column, '_id') ? (int) $value : $value);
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
     * @return array<string, string>
     */
    private function headers(string $email): array
    {
        return [
            'x-api-key' => EmployeeFixtures::tokenFor($email),
            'Accept' => 'application/ld+json',
            'Content-Type' => 'application/ld+json',
        ];
    }
}
