<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\DependencyInjection;

use Closure;
use Evp\Component\RestClientCommon\Middleware\TraceIdMiddleware as RestClientCommonTraceIdMiddleware;
use Evp\Component\RestClientMiddleware\TraceIdMiddleware as RestClientMiddlewareTraceIdMiddleware;
use Paysera\LoggingExtraBundle\Service\RestClientCommonTraceIdProvider;
use Paysera\LoggingExtraBundle\Service\RestClientMiddlewareTraceIdProvider;
use Paysera\LoggingExtraBundle\Service\TraceIdProvider;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

final class TraceIdForwardingConfigurator
{
    private const TRACE_ID_FORWARDING_ENABLED_FROM_ENVIRONMENT = 'paysera_logging_extra.trace_id_forwarding.enabled'
        . ' decides the container\'s wiring and cannot come from an environment variable.';
    private const TRACE_ID_FORWARDING_WITHOUT_LIBRARY = 'paysera_logging_extra.trace_id_forwarding.enabled is true,'
        . ' but no REST client library that can forward the trace ID is installed: install'
        . ' evp/lib-rest-client-common 4.3 or later, or evp/lib-rest-client-middleware 1.1 or later.';
    private const TRACE_ID_MIDDLEWARES = [
        'paysera_logging_extra.rest_client_common.trace_id_middleware' => [
            'middleware' => RestClientCommonTraceIdMiddleware::class,
            'provider' => RestClientCommonTraceIdProvider::class,
            'tag' => 'evp_rest_client.guzzle_middleware',
        ],
        'paysera_logging_extra.rest_client_middleware.trace_id_middleware' => [
            'middleware' => RestClientMiddlewareTraceIdMiddleware::class,
            'provider' => RestClientMiddlewareTraceIdProvider::class,
            'tag' => 'evp_rest_client_middleware.guzzle_middleware',
        ],
    ];

    private Closure $classExists;

    public function __construct(Closure $classExists)
    {
        $this->classExists = $classExists;
    }

    /**
     * @param mixed $enabled
     */
    public function configure(ContainerBuilder $container, $enabled): void
    {
        if (!is_bool($enabled)) {
            throw new InvalidConfigurationException(self::TRACE_ID_FORWARDING_ENABLED_FROM_ENVIRONMENT);
        }

        if (!$enabled) {
            return;
        }

        $registered = false;
        foreach (self::TRACE_ID_MIDDLEWARES as $serviceId => $middleware) {
            if (!($this->classExists)($middleware['middleware'])) {
                continue;
            }

            $definition = new Definition($middleware['middleware'], [
                new Definition($middleware['provider'], [new Reference(TraceIdProvider::class)]),
            ]);
            $definition->addTag($middleware['tag']);
            $container->setDefinition($serviceId, $definition);
            $registered = true;
        }

        if (!$registered) {
            throw new InvalidConfigurationException(self::TRACE_ID_FORWARDING_WITHOUT_LIBRARY);
        }
    }
}
