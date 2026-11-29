<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\Tests\Unit\DependencyInjection\Compiler;

use Paysera\LoggingExtraBundle\DependencyInjection\Compiler\MatchedRouteRecordProcessorFirstPass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

class MatchedRouteRecordProcessorFirstPassTest extends TestCase
{
    private const PROCESSOR_ID = 'paysera_logging_extra.processor.matched_route_record';

    public function testMovesPrototypeCallToTheEndOfEveryChildLogger(): void
    {
        $container = new ContainerBuilder();
        $prototype = $container->setDefinition('monolog.logger_prototype', new Definition());
        $prototype->addMethodCall('pushProcessor', [new Reference('first')]);
        $prototype->addMethodCall('pushProcessor', [new Reference(self::PROCESSOR_ID)]);
        $prototype->addMethodCall('pushProcessor', [new Reference('second')]);
        $requestLogger = $container->setDefinition('monolog.logger.request', new ChildDefinition('monolog.logger_prototype'));
        $requestLogger->addMethodCall('pushProcessor', [new Reference('channel')]);
        $appLogger = $container->setDefinition('monolog.logger', new ChildDefinition('monolog.logger_prototype'));
        $otherChild = $container->setDefinition('other', new ChildDefinition('other_parent'));

        (new MatchedRouteRecordProcessorFirstPass())->process($container);

        $this->assertSame(['first', 'second'], $this->pushedProcessors($prototype));
        $this->assertSame(['channel', self::PROCESSOR_ID], $this->pushedProcessors($requestLogger));
        $this->assertSame([self::PROCESSOR_ID], $this->pushedProcessors($appLogger));
        $this->assertSame([], $this->pushedProcessors($otherChild));
    }

    public function testMovesCallToTheEndOfEachLoggerThatHasIt(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition('monolog.logger_prototype', new Definition());
        $logger = $container->setDefinition('monolog.logger.request', new ChildDefinition('monolog.logger_prototype'));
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
        $prototype = $container->setDefinition('monolog.logger_prototype', new Definition());
        $prototype->addMethodCall('pushProcessor', [new Reference('first')]);
        $logger = $container->setDefinition('monolog.logger', new ChildDefinition('monolog.logger_prototype'));
        $logger->addMethodCall('pushProcessor', [new Reference('channel')]);

        (new MatchedRouteRecordProcessorFirstPass())->process($container);

        $this->assertSame(['first'], $this->pushedProcessors($prototype));
        $this->assertSame(['channel'], $this->pushedProcessors($logger));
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
