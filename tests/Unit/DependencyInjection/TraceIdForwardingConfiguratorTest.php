<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\Tests\Unit\DependencyInjection;

use Evp\Component\RestClientCommon\Middleware\TraceIdMiddleware as RestClientCommonTraceIdMiddleware;
use Evp\Component\RestClientMiddleware\TraceIdMiddleware as RestClientMiddlewareTraceIdMiddleware;
use Paysera\LoggingExtraBundle\DependencyInjection\TraceIdForwardingConfigurator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class TraceIdForwardingConfiguratorTest extends TestCase
{
    private const LIBRARY_MIDDLEWARES = [
        RestClientCommonTraceIdMiddleware::class,
        RestClientMiddlewareTraceIdMiddleware::class,
    ];

    /**
     * @dataProvider provideMissingLibraries
     *
     * @param string[][] $expectedMiddlewares
     */
    public function testTraceIdForwardingSkipsALibraryThatCannotForward(
        string $missingMiddlewareClass,
        array $expectedMiddlewares
    ): void {
        $this->assertSame($expectedMiddlewares, $this->configure(true, [$missingMiddlewareClass]));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function provideMissingLibraries(): array
    {
        return [
            'evp/lib-rest-client-common' => [
                'missingMiddlewareClass' => RestClientCommonTraceIdMiddleware::class,
                'expectedMiddlewares' => [[], ['paysera_logging_extra.rest_client_middleware.trace_id_middleware']],
            ],
            'evp/lib-rest-client-middleware' => [
                'missingMiddlewareClass' => RestClientMiddlewareTraceIdMiddleware::class,
                'expectedMiddlewares' => [['paysera_logging_extra.rest_client_common.trace_id_middleware'], []],
            ],
        ];
    }

    public function testEnabledTraceIdForwardingFailsTheBuildWhenNoLibraryCanForward(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage(
            'paysera_logging_extra.trace_id_forwarding.enabled is true, but no REST client library that can'
            . ' forward the trace ID is installed'
        );

        $this->configure(true, self::LIBRARY_MIDDLEWARES);
    }

    public function testDisabledTraceIdForwardingNeedsNoLibrary(): void
    {
        $this->assertSame([[], []], $this->configure(false, self::LIBRARY_MIDDLEWARES));
    }

    /**
     * @param string[] $missingMiddlewareClasses
     *
     * @return string[][]
     */
    private function configure(bool $enabled, array $missingMiddlewareClasses): array
    {
        $container = new ContainerBuilder();
        $configurator = new TraceIdForwardingConfigurator(
            static fn (string $class): bool => !in_array($class, $missingMiddlewareClasses, true)
                && class_exists($class)
        );
        $configurator->configure($container, $enabled);

        return [
            array_keys($container->findTaggedServiceIds('evp_rest_client.guzzle_middleware')),
            array_keys($container->findTaggedServiceIds('evp_rest_client_middleware.guzzle_middleware')),
        ];
    }
}
