<?php

declare(strict_types=1);

namespace Evp\Component\RestClientCommon\Middleware;

interface MiddlewareBuilderInterface
{
    public function buildGuzzleMiddleware(): callable;
}
