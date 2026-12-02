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

    /**
     * How many active admins exist, not counting the given employee (null counts all). Used by the rule "at least one active admin".
     * MySQL JSON_CONTAINS: the roles are stored as a JSON list.
     */
    public function countActiveAdminsExcept(?int $employeeId): int
    {
        return (int) $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM employee WHERE deactivated_at IS NULL AND JSON_CONTAINS(roles, :admin) = 1 AND (:id IS NULL OR id <> :id)',
            ['admin' => '"ROLE_ADMIN"', 'id' => $employeeId],
        );
    }
}
