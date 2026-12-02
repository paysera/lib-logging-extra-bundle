<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\Tests\Functional\Fixtures\Processor;

use Monolog\LogRecord;

class RouteParametersMaskingProcessor
{
    public function __invoke($record)
    {
        $context = $record['context'];
        if (!is_array($context['route_parameters'] ?? null)) {
            return $record;
        }
        $context['route_parameters'] = array_map(static fn ($value): string => '***', $context['route_parameters']);

        if ($record instanceof LogRecord) {
            return new LogRecord(
                $record->datetime,
                $record->channel,
                $record->level,
                $record->message,
                $context,
                $record->extra,
                $record->formatted
            );
        }

        $record['context'] = $context;
        return $record;
    }
}
