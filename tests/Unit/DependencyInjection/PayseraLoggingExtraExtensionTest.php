<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\Tests\Unit\DependencyInjection;

use Evp\Component\RestClientCommon\Middleware\TraceIdMiddleware as RestClientCommonTraceIdMiddleware;
use Evp\Component\RestClientMiddleware\TraceIdMiddleware as RestClientMiddlewareTraceIdMiddleware;
use Paysera\LoggingExtraBundle\DependencyInjection\PayseraLoggingExtraExtension;
use Paysera\LoggingExtraBundle\Service\RestClientCommonTraceIdProvider;
use Paysera\LoggingExtraBundle\Service\RestClientMiddlewareTraceIdProvider;
use Paysera\LoggingExtraBundle\Service\TraceIdProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\DependencyInjection\MergeExtensionConfigurationPass;

class PayseraLoggingExtraExtensionTest extends TestCase
{
    private const REST_CLIENT_COMMON_MIDDLEWARE = 'paysera_logging_extra.rest_client_common.trace_id_middleware';
    private const REST_CLIENT_MIDDLEWARE_MIDDLEWARE
        = 'paysera_logging_extra.rest_client_middleware.trace_id_middleware';
    private const REST_CLIENT_COMMON_TAG = 'evp_rest_client.guzzle_middleware';
    private const REST_CLIENT_MIDDLEWARE_TAG = 'evp_rest_client_middleware.guzzle_middleware';

    public function testTraceIdForwardingIsOffByDefault(): void
    {
        $this->assertSame([[], []], $this->findMiddlewares($this->load([])));
    }

    /**
     * @dataProvider provideTraceIdMiddlewares
     */
    public function testEnabledTraceIdForwardingRegistersTheLibraryMiddlewareWithItsTagAndAdapter(
        string $serviceId,
        string $middlewareClass,
        string $providerClass,
        string $tag
    ): void {
        $definition = $this
            ->load(['trace_id_forwarding' => ['enabled' => true]])
            ->getDefinition($serviceId)
        ;
        $provider = $definition->getArgument(0);

        $this->assertSame(
            [$middlewareClass, [$tag => [[]]], $providerClass, TraceIdProvider::class],
            [
                $definition->getClass(),
                $definition->getTags(),
                $provider->getClass(),
                (string)$provider->getArgument(0),
            ]
        );
    }

    /**
     * @return array<string, array<string, string>>
     */
    public static function provideTraceIdMiddlewares(): array
    {
        return [
            'evp/lib-rest-client-common' => [
                'serviceId' => self::REST_CLIENT_COMMON_MIDDLEWARE,
                'middlewareClass' => RestClientCommonTraceIdMiddleware::class,
                'providerClass' => RestClientCommonTraceIdProvider::class,
                'tag' => self::REST_CLIENT_COMMON_TAG,
            ],
            'evp/lib-rest-client-middleware' => [
                'serviceId' => self::REST_CLIENT_MIDDLEWARE_MIDDLEWARE,
                'middlewareClass' => RestClientMiddlewareTraceIdMiddleware::class,
                'providerClass' => RestClientMiddlewareTraceIdProvider::class,
                'tag' => self::REST_CLIENT_MIDDLEWARE_TAG,
            ],
        ];
    }

    public function testTraceIdForwardingCanBeEnabledWithTheShortForm(): void
    {
        $this->assertSame(
            [[self::REST_CLIENT_COMMON_MIDDLEWARE], [self::REST_CLIENT_MIDDLEWARE_MIDDLEWARE]],
            $this->findMiddlewares($this->load(['trace_id_forwarding' => true]))
        );
    }

    /**
     * @dataProvider provideMissingLibraries
     *
     * @param string[][] $expectedMiddlewares
     */
    public function testTraceIdForwardingSkipsALibraryThatCannotForward(
        string $missingMiddlewareClass,
        array $expectedMiddlewares
    ): void {
        $container = $this->load(
            ['trace_id_forwarding' => ['enabled' => true]],
            $this->createExtensionWithoutMiddlewareClasses([$missingMiddlewareClass])
        );

        $this->assertSame($expectedMiddlewares, $this->findMiddlewares($container));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function provideMissingLibraries(): array
    {
        return [
            'evp/lib-rest-client-common' => [
                'missingMiddlewareClass' => RestClientCommonTraceIdMiddleware::class,
                'expectedMiddlewares' => [[], [self::REST_CLIENT_MIDDLEWARE_MIDDLEWARE]],
            ],
            'evp/lib-rest-client-middleware' => [
                'missingMiddlewareClass' => RestClientMiddlewareTraceIdMiddleware::class,
                'expectedMiddlewares' => [[self::REST_CLIENT_COMMON_MIDDLEWARE], []],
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

        $this->load(['trace_id_forwarding' => ['enabled' => true]], $this->createExtensionWithoutLibraries());
    }

    public function testDisabledTraceIdForwardingNeedsNoLibrary(): void
    {
        $container = $this->load([], $this->createExtensionWithoutLibraries());

        $this->assertSame([[], []], $this->findMiddlewares($container));
    }

    /**
     * @dataProvider provideEnvironmentVariableSwitches
     *
     * @param string|array<string, string> $traceIdForwarding
     */
    public function testTraceIdForwardingCannotBeSwitchedByAnEnvironmentVariable(
        $traceIdForwarding,
        string $default
    ): void {
        $container = new ContainerBuilder();
        $container->registerExtension(new PayseraLoggingExtraExtension());
        $container->loadFromExtension('paysera_logging_extra', [
            'application_name' => 'app-something',
            'trace_id_forwarding' => $traceIdForwarding,
        ]);
        $container->setParameter('env(TRACE_ID_FORWARDING_ENABLED)', $default);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage(
            'paysera_logging_extra.trace_id_forwarding.enabled decides the container\'s wiring'
            . ' and cannot come from an environment variable.'
        );

        (new MergeExtensionConfigurationPass([]))->process($container);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function provideEnvironmentVariableSwitches(): array
    {
        $variable = '%env(bool:TRACE_ID_FORWARDING_ENABLED)%';

        return [
            'on' => ['traceIdForwarding' => ['enabled' => $variable], 'default' => '1'],
            'off' => ['traceIdForwarding' => ['enabled' => $variable], 'default' => '0'],
            'short form, on' => ['traceIdForwarding' => $variable, 'default' => '1'],
            'short form, off' => ['traceIdForwarding' => $variable, 'default' => '0'],
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config, ?PayseraLoggingExtraExtension $extension = null): ContainerBuilder
    {
        $container = new ContainerBuilder();
        ($extension ?? new PayseraLoggingExtraExtension())->load(
            [array_merge(['application_name' => 'app-something'], $config)],
            $container
        );

        return $container;
    }

    /**
     * @return string[][]
     */
    private function findMiddlewares(ContainerBuilder $container): array
    {
        return [
            array_keys($container->findTaggedServiceIds(self::REST_CLIENT_COMMON_TAG)),
            array_keys($container->findTaggedServiceIds(self::REST_CLIENT_MIDDLEWARE_TAG)),
        ];
    }

    private function createExtensionWithoutLibraries(): PayseraLoggingExtraExtension
    {
        return $this->createExtensionWithoutMiddlewareClasses([
            RestClientCommonTraceIdMiddleware::class,
            RestClientMiddlewareTraceIdMiddleware::class,
        ]);
    }

    /**
     * @param string[] $missingMiddlewareClasses
     */
    private function createExtensionWithoutMiddlewareClasses(
        array $missingMiddlewareClasses
    ): PayseraLoggingExtraExtension {
        return new class ($missingMiddlewareClasses) extends PayseraLoggingExtraExtension {
            /**
             * @var string[]
             */
            private array $missingMiddlewareClasses;

            /**
             * @param string[] $missingMiddlewareClasses
             */
            public function __construct(array $missingMiddlewareClasses)
            {
                $this->missingMiddlewareClasses = $missingMiddlewareClasses;
            }

            protected function middlewareClassExists(string $class): bool
            {
                return !in_array($class, $this->missingMiddlewareClasses, true)
                    && parent::middlewareClassExists($class);
            }
        };
    }
}
