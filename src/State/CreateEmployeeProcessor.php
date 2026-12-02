<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Employee;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Remembers the admin who creates an employee. The client cannot send it: createdBy is not in the write group.
 *
 * @implements ProcessorInterface<Employee, Employee>
 */
final readonly class CreateEmployeeProcessor implements ProcessorInterface
{
    /**
     * @param ProcessorInterface<Employee, Employee> $persistProcessor
     */
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persistProcessor,
        private Security $security,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Employee
    {
        $admin = $this->security->getUser();
        if ($admin instanceof Employee) {
            $data->setCreatedBy($admin);
        }

        return $this->persistProcessor->process($data, $operation, $uriVariables, $context);
    }
}
