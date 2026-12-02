<?php

namespace App\Tests\Repository;

use App\DataFixtures\EmployeeFixtures;
use App\Entity\ApiToken;
use App\Entity\Employee;
use App\Repository\EmployeeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Liip\TestFixturesBundle\Services\DatabaseToolCollection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class EmployeeRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private EmployeeRepository $employees;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $container->get(DatabaseToolCollection::class)->get()->loadFixtures([EmployeeFixtures::class]);
        $this->entityManager = $container->get('doctrine.orm.entity_manager');
        $this->employees = $container->get(EmployeeRepository::class);
        // Start without anything the fixtures left in the identity map.
        $this->entityManager->clear();
    }

    public function testLoadingTheEmployeeOfATokenDoesNotLoadAllHisTokens(): void
    {
        $employee = $this->employees->findByApiToken(EmployeeFixtures::API_TOKEN);

        $this->assertNotNull($employee);
        $tokens = $employee->getApiTokens();
        $this->assertInstanceOf(PersistentCollection::class, $tokens);
        // Every authenticated request loads the employee; the tokens are only needed by the token command.
        $this->assertFalse($tokens->isInitialized(), 'The tokens must be loaded only when somebody asks for them.');
    }

    public function testRemovingAnEmployeeRemovesHisTokens(): void
    {
        $employee = $this->entityManager->getRepository(Employee::class)->findOneBy(['email' => 'test@example.com']);
        $id = $employee->getId();
        $this->assertSame(1, $this->tokenCountOf($id));

        $this->entityManager->remove($employee);
        $this->entityManager->flush();

        $this->assertSame(0, $this->tokenCountOf($id));
        $this->assertSame(1, $this->entityManager->getRepository(ApiToken::class)->count([]), 'The token of the admin stays.');
    }

    private function tokenCountOf(int $employeeId): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM api_token WHERE employee_id = ?', [$employeeId]);
    }
}
