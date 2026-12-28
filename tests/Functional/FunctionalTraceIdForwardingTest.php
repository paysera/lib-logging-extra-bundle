<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\Tests\Functional;

use GuzzleHttp\Psr7\Request;
use Paysera\LoggingExtraBundle\Listener\TraceIdListener;
use Psr\Http\Message\RequestInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

class FunctionalTraceIdForwardingTest extends FunctionalTestCase
{
    private const TRACE_ID = '9f1c2e6a-7b40-4d2e-9c11-1e2f3a4b5c6d';

    private ContainerInterface $container;

    protected function setUp(): void
    {
        parent::setUp();

        $this->container = $this->setUpContainer('trace_id_forwarding.yml');
    }

    public function testBothMiddlewaresSendTheInboundTraceIdUntilTheIterationEnds(): void
    {
        $this->handleRequestWithHeaders([TraceIdListener::HEADER_NAME => self::TRACE_ID]);
        $duringIteration = $this->sendThroughBothMiddlewares();

        $this->container->get('public_iteration_end_listener')->afterIteration();

        $this->assertSame(
            [[self::TRACE_ID, self::TRACE_ID], ['', '']],
            [$duringIteration, $this->sendThroughBothMiddlewares()]
        );
    }

    public function testNoTraceIdIsSentWithoutAnInboundOne(): void
    {
        $this->handleRequestWithHeaders([]);

        $this->assertSame(['', ''], $this->sendThroughBothMiddlewares());
    }

    public function testAnInvalidInboundTraceIdIsNotSent(): void
    {
        $this->handleRequestWithHeaders([TraceIdListener::HEADER_NAME => "trace\r\nX-Injected: 1"]);

        $this->assertSame(['', ''], $this->sendThroughBothMiddlewares());
    }

    /**
     * @param array<string, string> $headers
     */
    private function handleRequestWithHeaders(array $headers): void
    {
        $this->handleRequest($this->createRequest('GET', '/index', '', $headers));
    }

    /**
     * @return string[]
     */
    private function sendThroughBothMiddlewares(): array
    {
        return [
            $this->send($this->container->get('public_rest_client_common_middleware')->buildGuzzleMiddleware()),
            $this->send($this->container->get('public_rest_client_middleware_middleware')),
        ];
    }

    private function send(callable $middleware): string
    {
        $handler = $middleware(
            static fn (RequestInterface $request): string => $request->getHeaderLine(TraceIdListener::HEADER_NAME)
        );

        return $handler(new Request('GET', 'http://internal.test/resource'), []);
    }
}
