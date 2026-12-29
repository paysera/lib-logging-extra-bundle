<?php

declare(strict_types=1);

namespace Evp\Component\RestClientCommon\Middleware;

use Psr\Http\Message\RequestInterface;

class TraceIdMiddleware implements MiddlewareBuilderInterface
{
    private TraceIdProviderInterface $traceIdProvider;

    public function __construct(TraceIdProviderInterface $traceIdProvider)
    {
        $this->traceIdProvider = $traceIdProvider;
    }

    public function buildGuzzleMiddleware(): callable
    {
        return function (callable $handler): callable {
            return function (RequestInterface $request, array $options) use ($handler) {
                $traceId = $this->traceIdProvider->getTraceId();

                return $handler(
                    in_array($traceId, [null, ''], true) || $request->hasHeader('Paysera-Trace-Id')
                        ? $request
                        : $request->withHeader('Paysera-Trace-Id', $traceId),
                    $options
                );
            };
        };
    }
}
