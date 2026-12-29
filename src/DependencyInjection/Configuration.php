<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        if (method_exists(TreeBuilder::class, 'getRootNode')) {
            $treeBuilder = new TreeBuilder('paysera_logging_extra');
            $rootNode = $treeBuilder->getRootNode();
        } else {
            $treeBuilder = new TreeBuilder();
            $rootNode = $treeBuilder->root('paysera_logging_extra');
        }

        $children = $rootNode->children();
        $children->scalarNode('application_name')->isRequired();
        $children->arrayNode('grouped_exceptions')->prototype('scalar');
        $children->append($this->createTraceIdForwardingNode());

        return $treeBuilder;
    }

    private function createTraceIdForwardingNode(): ArrayNodeDefinition
    {
        $node = new ArrayNodeDefinition('trace_id_forwarding');
        $node
            ->info(
                'Send the inbound Paysera-Trace-Id on every request of every REST client factory of the installed'
                . ' evp/lib-rest-client-common and evp/lib-rest-client-middleware, external partners included.'
            )
            ->canBeEnabled()
        ;

        return $node;
    }
}
