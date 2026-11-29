<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

final class MatchedRouteRecordProcessorFirstPass implements CompilerPassInterface
{
    private const PROCESSOR_ID = 'paysera_logging_extra.processor.matched_route_record';
    private const LOGGER_PROTOTYPE_ID = 'monolog.logger_prototype';
    private const PUSH_PROCESSOR_METHOD = 'pushProcessor';

    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition(self::LOGGER_PROTOTYPE_ID)) {
            $this->moveFromPrototypeToChildLoggers($container, $container->getDefinition(self::LOGGER_PROTOTYPE_ID));
        }

        foreach ($container->getDefinitions() as $definition) {
            $this->moveProcessorCallsLast($definition);
        }
    }

    private function moveFromPrototypeToChildLoggers(ContainerBuilder $container, Definition $prototype): void
    {
        $processorCalls = $this->findProcessorCalls($prototype);
        if ($processorCalls === []) {
            return;
        }

        $prototype->setMethodCalls(array_values(array_diff_key($prototype->getMethodCalls(), $processorCalls)));
        foreach ($container->getDefinitions() as $definition) {
            if ($definition instanceof ChildDefinition && $definition->getParent() === self::LOGGER_PROTOTYPE_ID) {
                $definition->setMethodCalls(array_merge($definition->getMethodCalls(), array_values($processorCalls)));
            }
        }
    }

    private function moveProcessorCallsLast(Definition $definition): void
    {
        $processorCalls = $this->findProcessorCalls($definition);
        if ($processorCalls === []) {
            return;
        }

        $definition->setMethodCalls(array_merge(
            array_values(array_diff_key($definition->getMethodCalls(), $processorCalls)),
            array_values($processorCalls)
        ));
    }

    /**
     * @return array<int, array>
     */
    private function findProcessorCalls(Definition $definition): array
    {
        return array_filter($definition->getMethodCalls(), static function (array $call): bool {
            $processor = $call[1][0] ?? null;

            return $call[0] === self::PUSH_PROCESSOR_METHOD
                && $processor instanceof Reference
                && (string) $processor === self::PROCESSOR_ID;
        });
    }
}
