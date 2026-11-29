<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

final class MatchedRouteRecordProcessorFirstPass implements CompilerPassInterface
{
    private const PROCESSOR_ID = 'paysera_logging_extra.processor.matched_route_record';
    private const PUSH_PROCESSOR_METHOD = 'pushProcessor';

    public function process(ContainerBuilder $container): void
    {
        $processorIds = $this->resolveProcessorIds($container);
        foreach ($container->getDefinitions() as $definition) {
            $this->moveProcessorCallsLast($definition, $processorIds);
        }
    }

    /**
     * @return string[]
     */
    private function resolveProcessorIds(ContainerBuilder $container): array
    {
        $processorIds = [self::PROCESSOR_ID];
        $id = self::PROCESSOR_ID;
        while ($container->hasAlias($id) && !in_array((string) $container->getAlias($id), $processorIds, true)) {
            $id = (string) $container->getAlias($id);
            $processorIds[] = $id;
        }

        return $processorIds;
    }

    /**
     * @param string[] $processorIds
     */
    private function moveProcessorCallsLast(Definition $definition, array $processorIds): void
    {
        $processorCalls = $this->findProcessorCalls($definition, $processorIds);
        if ($processorCalls === []) {
            return;
        }

        $definition->setMethodCalls(array_merge(
            array_values(array_diff_key($definition->getMethodCalls(), $processorCalls)),
            array_values($processorCalls)
        ));
    }

    /**
     * @param string[] $processorIds
     * @return array<int, array>
     */
    private function findProcessorCalls(Definition $definition, array $processorIds): array
    {
        return array_filter($definition->getMethodCalls(), static function (array $call) use ($processorIds): bool {
            $processor = $call[1][0] ?? null;

            return $call[0] === self::PUSH_PROCESSOR_METHOD
                && $processor instanceof Reference
                && in_array((string) $processor, $processorIds, true);
        });
    }
}
