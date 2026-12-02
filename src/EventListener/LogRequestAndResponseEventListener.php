<?php

namespace App\EventListener;

use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * A development tool: it logs the request and the full response, including personal data.
 * It exists in the dev environment only and writes to its own rotating file (see monolog.yaml).
 */
#[When('dev')]
#[AsEventListener(event: KernelEvents::TERMINATE, method: 'onKernelTerminate')]
#[WithMonologChannel('request_log')]
class LogRequestAndResponseEventListener
{
    /** Keys of the request body that are never logged in plain text. */
    private const SECRET_BODY_KEYS = ['password'];

    private LoggerInterface $logger;

    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    public function onKernelTerminate(TerminateEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();

        $this->logger->info('data', [
            'route' => $request->getMethod().' '.$request->getRequestUri(),
            'status' => $response->getStatusCode(),
            'request body' => $this->requestBody($request),
            'response' => json_decode($response->getContent(), true),
            'headers' => $this->maskSecrets($request->headers->all()),
        ]);
    }

    /**
     * The JSON body of the request (the API takes JSON-LD, so the form data of the request object stays empty).
     *
     * @return array<mixed>
     */
    private function requestBody(Request $request): array
    {
        $content = $request->getContent();
        if ('' !== $content) {
            $body = json_decode($content, true);
            if (\is_array($body)) {
                return $this->maskSecretKeys($body);
            }
        }

        return $request->request->all();
    }

    /**
     * @param array<mixed> $body
     *
     * @return array<mixed>
     */
    private function maskSecretKeys(array $body): array
    {
        foreach ($body as $key => $value) {
            if (\in_array($key, self::SECRET_BODY_KEYS, true)) {
                $body[$key] = '***';
            } elseif (\is_array($value)) {
                $body[$key] = $this->maskSecretKeys($value);
            }
        }

        return $body;
    }

    /**
     * The log must not contain the API token or other credentials.
     *
     * @param array<string, list<string|null>> $headers
     *
     * @return array<string, list<string|null>>
     */
    private function maskSecrets(array $headers): array
    {
        foreach (['x-api-key', 'authorization', 'cookie'] as $name) {
            if (isset($headers[$name])) {
                $headers[$name] = ['***'];
            }
        }

        return $headers;
    }
}
