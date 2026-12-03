<?php

namespace App\Tests;

use App\Message\CustomerCreated;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransport;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * Simulates what the worker does when a handler throws: it dispatches WorkerMessageFailedEvent.
 * The default retry strategy allows 3 retries (framework.messenger.transports.*.retry_strategy.max_retries).
 * "async" is an in-memory transport in test; "failed" is the real Doctrine transport (table messenger_messages).
 */
class MessengerFailureTransportTest extends KernelTestCase
{
    private EventDispatcherInterface $eventDispatcher;
    private InMemoryTransport $asyncTransport;
    private DoctrineTransport $failedTransport;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->eventDispatcher = $container->get('event_dispatcher');
        $async = $container->get('messenger.transport.async');
        $this->assertInstanceOf(InMemoryTransport::class, $async);
        $this->asyncTransport = $async;
        $failed = $container->get('messenger.transport.failed');
        $this->assertInstanceOf(DoctrineTransport::class, $failed);
        $this->failedTransport = $failed;
        $container->get(Connection::class)->executeStatement('DELETE FROM messenger_messages');
    }

    protected function tearDown(): void
    {
        static::getContainer()->get(Connection::class)->executeStatement('DELETE FROM messenger_messages');
        parent::tearDown();
    }

    public function testMessageWithRetriesLeftGoesBackToAsyncTransport(): void
    {
        $this->failHandling(new Envelope(new CustomerCreated(1), [new RedeliveryStamp(0)]));

        $this->assertCount(1, $this->asyncTransport->getSent());
        $this->assertSame(0, $this->failedTransport->getMessageCount());
    }

    public function testMessageWithoutRetriesLeftIsStoredInFailureTransport(): void
    {
        $this->failHandling(new Envelope(new CustomerCreated(1), [new RedeliveryStamp(3)]));

        $this->assertCount(0, $this->asyncTransport->getSent());
        $this->assertSame(1, $this->failedTransport->getMessageCount());

        $envelope = iterator_to_array($this->failedTransport->all())[0];
        $this->assertInstanceOf(CustomerCreated::class, $envelope->getMessage());
        $this->assertSame(1, $envelope->getMessage()->customerId);
        $this->assertSame('async', $envelope->last(SentToFailureTransportStamp::class)->getOriginalReceiverName());
    }

    /**
     * The fallback of CustomerCreatedProcessor when RabbitMQ is down: the message is sent straight to "failed"
     * with the stamps the worker would add. A person can show it and send it again by hand.
     */
    public function testMessageThatRabbitMqDidNotTakeCanBeRetriedByHand(): void
    {
        static::getContainer()->get(MessageBusInterface::class)->dispatch(new CustomerCreated(7), [
            new TransportNamesStamp(['failed']),
            new SentToFailureTransportStamp('async'),
            ErrorDetailsStamp::create(new TransportException('Connection refused')),
        ]);

        $this->assertCount(0, $this->asyncTransport->getSent());
        $this->assertSame(1, $this->failedTransport->getMessageCount());

        $application = new Application(static::$kernel);
        $show = new CommandTester($application->find('messenger:failed:show'));
        $show->execute([]);
        $this->assertStringContainsString('Connection refused', $show->getDisplay());

        $handled = [];
        $this->eventDispatcher->addListener(WorkerMessageHandledEvent::class, static function (WorkerMessageHandledEvent $event) use (&$handled): void {
            $handled[] = $event->getEnvelope();
        });
        $retry = new CommandTester($application->find('messenger:failed:retry'));
        $retry->execute(['--force' => true]);

        $this->assertCount(1, $handled);
        $this->assertSame(7, $handled[0]->getMessage()->customerId);
        $this->assertCount(1, $handled[0]->all(HandledStamp::class));
        $this->assertSame(0, $this->failedTransport->getMessageCount());
        $this->assertCount(0, $this->asyncTransport->getSent());
    }

    private function failHandling(Envelope $envelope): void
    {
        $this->eventDispatcher->dispatch(
            new WorkerMessageFailedEvent($envelope, 'async', new \RuntimeException('Handler failed.'))
        );
    }
}
