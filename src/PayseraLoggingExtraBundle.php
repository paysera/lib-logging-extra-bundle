<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle;

use Paysera\LoggingExtraBundle\DependencyInjection\Compiler\MatchedRouteRecordProcessorFirstPass;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

class PayseraLoggingExtraBundle extends Bundle
{
    private const AFTER_MONOLOG_PROCESSORS_PRIORITY = -10;

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(
            new MatchedRouteRecordProcessorFirstPass(),
            PassConfig::TYPE_BEFORE_OPTIMIZATION,
            self::AFTER_MONOLOG_PROCESSORS_PRIORITY
        );
    }
}
