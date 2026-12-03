<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Customer;
use App\Message\CustomerCreated;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

/**
 * Persists the customer with API Platform's own processor, then announces it on the message bus.
 *
 * The customer is already saved when the message is sent, so a failing send must not turn the request
 * into an error. If RabbitMQ cannot take the message, it is stored in the failure transport instead
 * (table messenger_messages): a person checks it with messenger:failed:show and sends it again with
 * messenger:failed:retry.
 *
 * @implements ProcessorInterface<Customer, Customer>
 */
final readonly class CustomerCreatedProcessor implements ProcessorInterface
{
    /**
     * @param ProcessorInterface<Customer, Customer> $persistProcessor
     */
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persistProcessor,
        private MessageBusInterface $bus,
        private LoggerInterface $logger,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Customer
    {
        $customer = $this->persistProcessor->process($data, $operation, $uriVariables, $context);
        $message = new CustomerCreated($customer->getId());

        try {
            $this->bus->dispatch($message);
        } catch (TransportException $e) {
            $this->logger->warning('Could not send CustomerCreated to RabbitMQ; it is stored in the failure transport.', [
                'customerId' => $customer->getId(),
                'exception' => $e,
            ]);

            // The same stamps the worker adds when it moves a failed message, so messenger:failed:show
            // shows the original transport and the error.
            $this->bus->dispatch($message, [
                new TransportNamesStamp(['failed']),
                new SentToFailureTransportStamp('async'),
                ErrorDetailsStamp::create($e),
            ]);
        }

        return $customer;
    }
}
