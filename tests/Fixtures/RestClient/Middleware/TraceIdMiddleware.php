<?php

declare(strict_types=1);

namespace Evp\Component\RestClientMiddleware;

use Psr\Http\Message\RequestInterface;

class TraceIdMiddleware
{
    private TraceIdProviderInterface $traceIdProvider;

    public function __construct(TraceIdProviderInterface $traceIdProvider)
    {
        $this->traceIdProvider = $traceIdProvider;
    }

    public function __invoke(callable $handler): callable
    {
        return function (RequestInterface $request, array $options) use ($handler) {
            $traceId = $this->traceIdProvider->getTraceId();

            return $handler(
                $traceId === null || $request->hasHeader('Paysera-Trace-Id')
                    ? $request
                    : $request->withHeader('Paysera-Trace-Id', $traceId),
                $options
            );
        };
    }
}
