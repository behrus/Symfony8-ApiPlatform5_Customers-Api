<?php

namespace App\Tests\EventListener;

use App\EventListener\LogRequestAndResponseEventListener;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The request log is a development tool: it holds personal data, so it must not run in test or prod.
 */
class LogRequestAndResponseEventListenerRegistrationTest extends KernelTestCase
{
    public function testListenerIsNotRegisteredInTheTestEnvironment(): void
    {
        self::bootKernel();

        $this->assertFalse($this->isRegistered(), 'The request log must run in dev only.');
    }

    public function testListenerIsRegisteredInTheDevEnvironment(): void
    {
        self::bootKernel(['environment' => 'dev', 'debug' => true]);

        $this->assertTrue($this->isRegistered());
    }

    private function isRegistered(): bool
    {
        /** @var EventDispatcherInterface $dispatcher */
        $dispatcher = self::$kernel->getContainer()->get('event_dispatcher');
        foreach ($dispatcher->getListeners(KernelEvents::TERMINATE) as $listener) {
            if (\is_array($listener) && $listener[0] instanceof LogRequestAndResponseEventListener) {
                return true;
            }
        }

        return false;
    }
}
