<?php

namespace App\Tests\EventListener;

use App\EventListener\LogRequestAndResponseEventListener;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * The request log must never contain the API token or other credentials (see maskSecrets()).
 */
class LogRequestAndResponseEventListenerTest extends TestCase
{
    private const TOKEN = 'super-secret-api-token';

    public function testSecretHeadersAreMasked(): void
    {
        $logger = $this->terminate();

        $headers = $logger->records[0]['context']['headers'];
        $this->assertSame(['***'], $headers['x-api-key']);
        $this->assertSame(['***'], $headers['authorization']);
        $this->assertSame(['***'], $headers['cookie']);
    }

    public function testHarmlessHeadersStayUnchanged(): void
    {
        $logger = $this->terminate();

        $this->assertSame(['application/ld+json'], $logger->records[0]['context']['headers']['accept']);
    }

    public function testNoSecretIsInTheLoggedData(): void
    {
        $logger = $this->terminate();

        $logged = json_encode($logger->records, \JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString(self::TOKEN, $logged);
        $this->assertStringNotContainsString('Bearer', $logged);
        $this->assertStringNotContainsString('PHPSESSID', $logged);
    }

    public function testRouteAndStatusAreLogged(): void
    {
        $logger = $this->terminate();

        $this->assertCount(1, $logger->records);
        $this->assertSame('info', $logger->records[0]['level']);
        $this->assertSame('GET /api/customers', $logger->records[0]['context']['route']);
        $this->assertSame(200, $logger->records[0]['context']['status']);
    }

    /**
     * Runs the listener with a request that carries all three secret headers.
     */
    private function terminate(): object
    {
        $logger = new class extends AbstractLogger {
            /** @var list<array{level: mixed, message: string|\Stringable, context: array<string, mixed>}> */
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = ['level' => $level, 'message' => $message, 'context' => $context];
            }
        };
        $request = Request::create('/api/customers', 'GET', [], [], [], [
            'HTTP_X_API_KEY' => self::TOKEN,
            'HTTP_AUTHORIZATION' => 'Bearer '.self::TOKEN,
            'HTTP_COOKIE' => 'PHPSESSID='.self::TOKEN,
            'HTTP_ACCEPT' => 'application/ld+json',
        ]);
        $event = new TerminateEvent($this->createStub(HttpKernelInterface::class), $request, new Response('{"ok":true}'));

        (new LogRequestAndResponseEventListener($logger))->onKernelTerminate($event);

        return $logger;
    }
}
