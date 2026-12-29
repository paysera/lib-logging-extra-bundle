<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

$restClientStandIns = [
    'Evp\Component\RestClientCommon\Middleware\MiddlewareBuilderInterface' => 'Common/MiddlewareBuilderInterface.php',
    'Evp\Component\RestClientCommon\Middleware\TraceIdProviderInterface' => 'Common/TraceIdProviderInterface.php',
    'Evp\Component\RestClientCommon\Middleware\TraceIdMiddleware' => 'Common/TraceIdMiddleware.php',
    'Evp\Component\RestClientMiddleware\TraceIdProviderInterface' => 'Middleware/TraceIdProviderInterface.php',
    'Evp\Component\RestClientMiddleware\TraceIdMiddleware' => 'Middleware/TraceIdMiddleware.php',
];

foreach ($restClientStandIns as $name => $file) {
    if (!interface_exists($name) && !class_exists($name)) {
        require __DIR__ . '/Fixtures/RestClient/' . $file;
    }
}
