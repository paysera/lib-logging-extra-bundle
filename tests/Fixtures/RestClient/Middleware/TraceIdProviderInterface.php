<?php

declare(strict_types=1);

namespace Evp\Component\RestClientMiddleware;

interface TraceIdProviderInterface
{
    public function getTraceId(): ?string;
}
