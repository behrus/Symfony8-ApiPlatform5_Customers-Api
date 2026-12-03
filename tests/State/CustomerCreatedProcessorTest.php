<?php

namespace App\Tests\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Customer;
use App\Message\CustomerCreated;
use App\State\CustomerCreatedProcessor;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

/**
 * The customer is saved before the message is sent. If RabbitMQ cannot take the message,
 * the message is stored in the failure transport instead, so a person can send it again later
 * (messenger:failed:show, messenger:failed:retry), and the client still gets the saved customer.
 */
class CustomerCreatedProcessorTest extends TestCase
{
    public function testMessageIsSentToTheBus(): void
    {
        $bus = new RecordingBus(failFirstDispatch: false);
        $logger = new CollectingLogger();

        $result = $this->processor($bus, $logger)->process(new Customer(), new Post());

        $this->assertSame(42, $result->getId());
        $this->assertCount(1, $bus->dispatched);
        $this->assertEquals(new CustomerCreated(42), $bus->dispatched[0]->getMessage());
        $this->assertSame([], $bus->dispatched[0]->all());
        $this->assertSame([], $logger->records);
    }

    public function testMessageGoesToTheFailureTransportWhenRabbitMqIsDown(): void
    {
        $bus = new RecordingBus(failFirstDispatch: true);
        $logger = new CollectingLogger();

        $result = $this->processor($bus, $logger)->process(new Customer(), new Post());

        $this->assertSame(42, $result->getId());
        $this->assertCount(2, $bus->dispatched);
        $fallback = $bus->dispatched[1];
        $this->assertEquals(new CustomerCreated(42), $fallback->getMessage());
        $this->assertSame(['failed'], $fallback->last(TransportNamesStamp::class)?->getTransportNames());
        $this->assertSame('async', $fallback->last(SentToFailureTransportStamp::class)?->getOriginalReceiverName());
        $this->assertSame('Connection refused', $fallback->last(ErrorDetailsStamp::class)?->getExceptionMessage());
        $this->assertCount(1, $logger->records);
        $this->assertSame('warning', $logger->records[0]['level']);
        $this->assertSame(42, $logger->records[0]['context']['customerId']);
    }

    private function processor(RecordingBus $bus, CollectingLogger $logger): CustomerCreatedProcessor
    {
        $persist = new /** @implements ProcessorInterface<Customer, Customer> */ class implements ProcessorInterface {
            public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Customer
            {
                (new \ReflectionProperty(Customer::class, 'id'))->setValue($data, 42);

                return $data;
            }
        };

        return new CustomerCreatedProcessor($persist, $bus, $logger);
    }
}

/**
 * Records every dispatched envelope; the first dispatch can fail like an unreachable RabbitMQ.
 */
final class RecordingBus implements MessageBusInterface
{
    /** @var list<Envelope> */
    public array $dispatched = [];

    public function __construct(private bool $failFirstDispatch)
    {
    }

    public function dispatch(object $message, array $stamps = []): Envelope
    {
        $envelope = Envelope::wrap($message, $stamps);
        $this->dispatched[] = $envelope;

        if ($this->failFirstDispatch) {
            $this->failFirstDispatch = false;
            throw new TransportException('Connection refused');
        }

        return $envelope;
    }
}

final class CollectingLogger extends AbstractLogger
{
    /** @var list<array{level: mixed, message: string|\Stringable, context: array<mixed>}> */
    public array $records = [];

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->records[] = ['level' => $level, 'message' => $message, 'context' => $context];
    }
}
