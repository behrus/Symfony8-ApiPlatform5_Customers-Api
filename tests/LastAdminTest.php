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
 * At least one active admin must always remain: the last one can neither lose the admin role nor be deactivated.
 * A deactivated admin does not count.
 */
class LastAdminTest extends ApiTestCase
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

    public function testTheOnlyAdminCannotTakeHisOwnAdminRoleAway(): void
    {
        $response = $this->patch($this->idOf('admin@example.com'), ['roles' => []]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(['roles'], $this->violatedFields($response));
        $this->assertStringContainsString('active admin', $response->getContent(false));
        $this->assertContains('ROLE_ADMIN', $this->rolesOf('admin@example.com'), 'The roles stay unchanged.');
    }

    public function testTheOnlyAdminCannotDeactivateHimself(): void
    {
        $response = $this->patch($this->idOf('admin@example.com'), ['active' => false]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(['active'], $this->violatedFields($response));
        $this->assertNull($this->deactivatedAt('admin@example.com'));
    }

    public function testAnAdminCanBeDemotedWhenAnotherActiveAdminExists(): void
    {
        $this->createSecondAdmin();

        $this->patch($this->idOf('second-admin@example.com'), ['roles' => []]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertNotContains('ROLE_ADMIN', $this->rolesOf('second-admin@example.com'));
    }

    public function testAnAdminCanDemoteHimselfWhenAnotherActiveAdminExists(): void
    {
        $this->createSecondAdmin();

        $this->patch($this->idOf('admin@example.com'), ['roles' => []]);

        $this->assertResponseStatusCodeSame(200);
        $this->client->request('GET', '/api/employees', ['headers' => $this->headers('admin@example.com')]);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testTheLastRemainingAdminCannotStepDownAfterTheOtherWasDemoted(): void
    {
        $this->createSecondAdmin();
        $this->patch($this->idOf('second-admin@example.com'), ['roles' => []]);
        $this->assertResponseStatusCodeSame(200);

        $this->patch($this->idOf('admin@example.com'), ['roles' => []]);

        $this->assertResponseStatusCodeSame(422);
    }

    public function testADeactivatedAdminDoesNotCount(): void
    {
        $this->createSecondAdmin();
        $this->patch($this->idOf('second-admin@example.com'), ['active' => false]);
        $this->assertResponseStatusCodeSame(200, 'Another admin stays active, so this is allowed.');

        $this->patch($this->idOf('admin@example.com'), ['roles' => []]);

        $this->assertResponseStatusCodeSame(422);
    }

    public function testActivatingADeactivatedAdminIsAllowedAndCountsAgain(): void
    {
        $this->createSecondAdmin();
        $this->patch($this->idOf('second-admin@example.com'), ['active' => false]);
        $this->patch($this->idOf('second-admin@example.com'), ['active' => true]);
        $this->assertResponseStatusCodeSame(200);

        $this->patch($this->idOf('admin@example.com'), ['roles' => []]);

        $this->assertResponseStatusCodeSame(200);
    }

    public function testAPromotedEmployeeLetsTheFirstAdminStepDown(): void
    {
        $this->patch($this->idOf('test@example.com'), ['roles' => ['ROLE_ADMIN']]);
        $this->assertResponseStatusCodeSame(200);

        $this->patch($this->idOf('admin@example.com'), ['active' => false]);

        $this->assertResponseStatusCodeSame(200);
    }

    public function testADeactivatedAdminCanBeDeletedAsLongAsAnotherActiveAdminRemains(): void
    {
        $this->createSecondAdmin();
        $id = $this->idOf('second-admin@example.com');
        $this->patch($id, ['active' => false]);

        $this->client->request('DELETE', '/api/employees/'.$id, ['headers' => $this->headers('admin@example.com')]);

        $this->assertResponseStatusCodeSame(204);
    }

    public function testCreatingAnEmployeeIsNotBlocked(): void
    {
        $this->client->request('POST', '/api/employees', [
            'headers' => $this->headers('admin@example.com'),
            'json' => ['email' => 'plain@example.com'],
        ]);

        $this->assertResponseStatusCodeSame(201);
    }

    public function testAChangeToAPlainEmployeeIsNotBlockedWhenNoActiveAdminIsLeft(): void
    {
        // An odd state, for example after a manual change in the database: nobody is an active admin.
        $this->entityManager->getConnection()->executeStatement('UPDATE employee SET deactivated_at = NOW() WHERE email = ?', ['admin@example.com']);
        $employee = $this->entityManager->getRepository(Employee::class)->findOneBy(['email' => 'test@example.com']);
        $employee->setEmail('renamed@example.com');

        $violations = static::getContainer()->get('validator')->validate($employee);

        $messages = [];
        foreach ($violations as $violation) {
            $messages[] = $violation->getMessage();
        }
        $this->assertNotContains('At least one active admin must remain.', $messages, 'Only an active admin who stops being one can break the rule.');
    }

    private function createSecondAdmin(): void
    {
        $admin = new Employee();
        $admin->setEmail('second-admin@example.com');
        $admin->setRoles(['ROLE_ADMIN']);
        $this->entityManager->persist($admin);
        $this->entityManager->flush();
    }

    private function idOf(string $email): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne('SELECT id FROM employee WHERE email = ?', [$email]);
    }

    /**
     * @return list<string>
     */
    private function rolesOf(string $email): array
    {
        return json_decode((string) $this->entityManager->getConnection()->fetchOne('SELECT roles FROM employee WHERE email = ?', [$email]), true);
    }

    private function deactivatedAt(string $email): mixed
    {
        return $this->entityManager->getConnection()->fetchOne('SELECT deactivated_at FROM employee WHERE email = ?', [$email]) ?: null;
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
     * @return list<string>
     */
    private function violatedFields(ResponseInterface $response): array
    {
        return array_values(array_unique(array_column($response->toArray(false)['violations'] ?? [], 'propertyPath')));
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
