<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\Service;

use Evp\Component\RestClientMiddleware\TraceIdProviderInterface;

final class RestClientMiddlewareTraceIdProvider implements TraceIdProviderInterface
{
    private TraceIdProvider $traceIdProvider;

    public function __construct(TraceIdProvider $traceIdProvider)
    {
        $this->traceIdProvider = $traceIdProvider;
    }

    public function getTraceId(): ?string
    {
        return $this->traceIdProvider->getTraceId();
    }
}
