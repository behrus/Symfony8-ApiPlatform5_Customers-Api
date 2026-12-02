<?php

namespace App\Validator;

use App\Entity\Employee;
use App\Repository\EmployeeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class AtLeastOneActiveAdminValidator extends ConstraintValidator
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EmployeeRepository $employees,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof AtLeastOneActiveAdmin) {
            throw new UnexpectedTypeException($constraint, AtLeastOneActiveAdmin::class);
        }
        if (!$value instanceof Employee) {
            throw new UnexpectedValueException($value, Employee::class);
        }

        $isActiveAdmin = $value->isActive() && $value->hasAdminRole();
        if ($isActiveAdmin || !$this->wasActiveAdmin($value)) {
            return;
        }

        // He stops being an active admin: refuse if nobody else is one.
        if (0 === $this->employees->countActiveAdminsExcept($value->getId())) {
            $this->context->buildViolation($constraint->message)
                ->atPath($value->isActive() ? 'roles' : 'active')
                ->addViolation();
        }
    }

    /**
     * Looks at the state in the database (before the change of this request); a new employee was never an admin.
     */
    private function wasActiveAdmin(Employee $employee): bool
    {
        if (!$this->entityManager->contains($employee)) {
            return false;
        }

        $original = $this->entityManager->getUnitOfWork()->getOriginalEntityData($employee);

        return null === ($original['deactivatedAt'] ?? null) && \in_array('ROLE_ADMIN', $original['roles'] ?? [], true);
    }
}
