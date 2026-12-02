<?php

namespace App\Tests\MessageHandler;

use App\Message\CustomerCreated;
use App\MessageHandler\CustomerCreatedHandler;
use Psr\Log\AbstractLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

/**
 * The worker runs the handler; a missing registration would only show up there.
 */
class CustomerCreatedHandlerTest extends KernelTestCase
{
    public function testHandlerIsRegisteredForCustomerCreated(): void
    {
        self::bootKernel();

        // A ReceivedStamp says "this message came from a transport", so the bus handles it instead of sending it again.
        $envelope = self::getContainer()->get(MessageBusInterface::class)
            ->dispatch(new Envelope(new CustomerCreated(42), [new ReceivedStamp('async')]));

        $handled = $envelope->all(HandledStamp::class);
        $this->assertCount(1, $handled);
        $this->assertStringContainsString(CustomerCreatedHandler::class, $handled[0]->getHandlerName());
    }

    public function testHandlerLogsTheCustomerId(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<array{level: mixed, message: string|\Stringable, context: array<string, mixed>}> */
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = ['level' => $level, 'message' => $message, 'context' => $context];
            }
        };

        (new CustomerCreatedHandler($logger))(new CustomerCreated(42));

        $this->assertCount(1, $logger->records);
        $this->assertSame('info', $logger->records[0]['level']);
        $this->assertSame('Customer created.', $logger->records[0]['message']);
        $this->assertSame(['customerId' => 42], $logger->records[0]['context']);
    }
}
