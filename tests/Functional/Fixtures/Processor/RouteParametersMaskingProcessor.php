<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\Tests\Functional\Fixtures\Processor;

class RouteParametersMaskingProcessor
{
    public function __invoke(array $record): array
    {
        $context = $record['context'];
        if (!is_array($context['route_parameters'] ?? null)) {
            return $record;
        }
        $context['route_parameters'] = array_map(static function (): string {
            return '***';
        }, $context['route_parameters']);

        $record['context'] = $context;
        return $record;
    }
}
