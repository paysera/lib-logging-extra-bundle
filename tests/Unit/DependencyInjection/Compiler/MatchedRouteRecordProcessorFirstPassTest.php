<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\Tests\Unit\DependencyInjection\Compiler;

use Paysera\LoggingExtraBundle\DependencyInjection\Compiler\MatchedRouteRecordProcessorFirstPass;
use Paysera\LoggingExtraBundle\PayseraLoggingExtraBundle;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

class MatchedRouteRecordProcessorFirstPassTest extends TestCase
{
    private const PROCESSOR_ID = 'paysera_logging_extra.processor.matched_route_record';

    public function testMovesProcessorCallToTheEndOfEachDefinitionThatHasIt(): void
    {
        $container = new ContainerBuilder();
        $logger = $container->setDefinition('monolog.logger.request', new Definition());
        $logger->addMethodCall('pushProcessor', [new Reference(self::PROCESSOR_ID)]);
        $logger->addMethodCall('useMicrosecondTimestamps', [true]);
        $logger->addMethodCall('pushProcessor', [new Reference('channel')]);

        (new MatchedRouteRecordProcessorFirstPass())->process($container);

        $this->assertSame(
            ['useMicrosecondTimestamps', 'pushProcessor', 'pushProcessor'],
            array_column($logger->getMethodCalls(), 0)
        );
        $this->assertSame(['channel', self::PROCESSOR_ID], $this->pushedProcessors($logger));
    }

    public function testLeavesDefinitionsWithoutTheProcessorUnchanged(): void
    {
        $container = new ContainerBuilder();
        $logger = $container->setDefinition('monolog.logger', new Definition());
        $logger->addMethodCall('pushProcessor', [new Reference('first')]);
        $logger->addMethodCall('pushProcessor', [new Reference('second')]);

        (new MatchedRouteRecordProcessorFirstPass())->process($container);

        $this->assertSame(['first', 'second'], $this->pushedProcessors($logger));
    }

    public function testRunsAfterChildLoggersInheritPrototypeCalls(): void
    {
        $container = new ContainerBuilder();
        $prototype = $container->setDefinition('monolog.logger_prototype', new Definition(\stdClass::class));
        $prototype->setAbstract(true);
        $prototype->addMethodCall('pushProcessor', [new Reference(self::PROCESSOR_ID)]);
        $prototype->addMethodCall('pushProcessor', [new Reference('every_channel')]);
        foreach ([self::PROCESSOR_ID, 'every_channel', 'channel', 'late_channel'] as $processorId) {
            $container->setDefinition($processorId, new Definition(\stdClass::class))->setPublic(true);
        }
        $requestLogger = new ChildDefinition('monolog.logger_prototype');
        $requestLogger->setPublic(true);
        $requestLogger->addMethodCall('pushProcessor', [new Reference('channel')]);
        $container->setDefinition('monolog.logger.request', $requestLogger);
        $container->addCompilerPass(
            new class () implements CompilerPassInterface {
                public function process(ContainerBuilder $container): void
                {
                    $lateLogger = new ChildDefinition('monolog.logger_prototype');
                    $lateLogger->setPublic(true);
                    $lateLogger->addMethodCall('pushProcessor', [new Reference('late_channel')]);
                    $container->setDefinition('monolog.logger.late', $lateLogger);
                }
            },
            PassConfig::TYPE_BEFORE_OPTIMIZATION,
            -1000
        );
        (new PayseraLoggingExtraBundle())->build($container);

        $container->compile();

        $this->assertSame(
            ['every_channel', 'channel', self::PROCESSOR_ID],
            $this->pushedProcessors($container->getDefinition('monolog.logger.request'))
        );
        $this->assertSame(
            ['every_channel', 'late_channel', self::PROCESSOR_ID],
            $this->pushedProcessors($container->getDefinition('monolog.logger.late'))
        );
    }

    public function testFollowsTheDecoratorOfTheProcessor(): void
    {
        $container = new ContainerBuilder();
        $prototype = $container->setDefinition('monolog.logger_prototype', new Definition(\stdClass::class));
        $prototype->setAbstract(true);
        $prototype->addMethodCall('pushProcessor', [new Reference(self::PROCESSOR_ID)]);
        $container->setDefinition(self::PROCESSOR_ID, new Definition(\stdClass::class))->setPublic(true);
        $container->setDefinition('channel', new Definition(\stdClass::class))->setPublic(true);
        $container->setDefinition('processor_decorator', new Definition(\stdClass::class))
            ->setPublic(true)
            ->setDecoratedService(self::PROCESSOR_ID);
        $requestLogger = new ChildDefinition('monolog.logger_prototype');
        $requestLogger->setPublic(true);
        $requestLogger->addMethodCall('pushProcessor', [new Reference('channel')]);
        $container->setDefinition('monolog.logger.request', $requestLogger);
        (new PayseraLoggingExtraBundle())->build($container);

        $container->compile();

        $this->assertSame(
            ['channel', 'processor_decorator'],
            $this->pushedProcessors($container->getDefinition('monolog.logger.request'))
        );
    }

    /**
     * @return string[]
     */
    private function pushedProcessors(Definition $definition): array
    {
        $processors = [];
        foreach ($definition->getMethodCalls() as [$method, $arguments]) {
            if ($method === 'pushProcessor') {
                $processors[] = (string) $arguments[0];
            }
        }

        return $processors;
    }
}
