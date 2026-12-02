<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Employee;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Deletes an employee for real (his tokens go with him), but only after he was deactivated.
 * This protects against a wrong click: an employee who leaves is deactivated first (PATCH active=false).
 *
 * @implements ProcessorInterface<Employee, void>
 */
final readonly class DeleteEmployeeProcessor implements ProcessorInterface
{
    /**
     * @param ProcessorInterface<Employee, void> $removeProcessor
     */
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.remove_processor')]
        private ProcessorInterface $removeProcessor,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        if ($data->isActive()) {
            throw new ConflictHttpException('The employee is active. Deactivate him first (PATCH with {"active": false}), then delete him.');
        }

        $this->removeProcessor->process($data, $operation, $uriVariables, $context);
    }
}
