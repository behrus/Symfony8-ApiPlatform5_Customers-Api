<?php

namespace App\Repository;

use App\Entity\ApiToken;
use App\Entity\Employee;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Employee>
 *
 * @method Employee|null find($id, $lockMode = null, $lockVersion = null)
 * @method Employee|null findOneBy(array<string, mixed> $criteria, array<string, string>|null $orderBy = null)
 * @method Employee[]    findAll()
 * @method Employee[]    findBy(array<string, mixed> $criteria, array<string, string>|null $orderBy = null, $limit = null, $offset = null)
 */
class EmployeeRepository extends ServiceEntityRepository
{
    private ApiTokenRepository $apiTokenRepository;

    public function __construct(ManagerRegistry $registry, ApiTokenRepository $apiTokenRepository)
    {
        parent::__construct($registry, Employee::class);
        $this->apiTokenRepository = $apiTokenRepository;
    }

    public function findByApiToken(string $apiToken): ?Employee
    {
        return $this->apiTokenRepository->findOneBy(['tokenHash' => ApiToken::hash($apiToken)])?->getEmployee();
    }
}
