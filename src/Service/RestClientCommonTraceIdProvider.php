<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\Service;

use Evp\Component\RestClientCommon\Middleware\TraceIdProviderInterface;

final class RestClientCommonTraceIdProvider implements TraceIdProviderInterface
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
