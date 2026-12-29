<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\Tests\Unit\Service;

use Evp\Component\RestClientMiddleware\TraceIdProviderInterface;
use Paysera\LoggingExtraBundle\Service\RestClientMiddlewareTraceIdProvider;
use Paysera\LoggingExtraBundle\Service\TraceIdProvider;
use PHPUnit\Framework\TestCase;

class RestClientMiddlewareTraceIdProviderTest extends TestCase
{
    private const TRACE_ID = '9f1c2e6a-7b40-4d2e-9c11-1e2f3a4b5c6d';

    public function testReturnsTheInboundTraceIdThroughTheLibraryInterface(): void
    {
        $traceIdProvider = new TraceIdProvider();
        $traceIdProvider->setTraceId(self::TRACE_ID);

        $provider = new RestClientMiddlewareTraceIdProvider($traceIdProvider);

        $this->assertInstanceOf(TraceIdProviderInterface::class, $provider);
        $this->assertSame(self::TRACE_ID, $provider->getTraceId());
    }

    public function testReturnsNullWithoutAnInboundTraceId(): void
    {
        $this->assertNull((new RestClientMiddlewareTraceIdProvider(new TraceIdProvider()))->getTraceId());
    }

    public function testReadsTheCurrentValueOnEveryCall(): void
    {
        $traceIdProvider = new TraceIdProvider();
        $provider = new RestClientMiddlewareTraceIdProvider($traceIdProvider);

        $traceIdProvider->setTraceId(self::TRACE_ID);
        $first = $provider->getTraceId();
        $traceIdProvider->resetTraceId();

        $this->assertSame([self::TRACE_ID, null], [$first, $provider->getTraceId()]);
    }
}
