<?php

declare(strict_types=1);

namespace Evp\Component\RestClientCommon\Middleware;

interface TraceIdProviderInterface
{
    public function getTraceId(): ?string;
}
