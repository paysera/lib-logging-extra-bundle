<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\Service\Processor;

use Monolog\Processor\ProcessorInterface;
use Paysera\LoggingExtraBundle\Service\MatchedRouteContextRedactor;

class MatchedRouteRecordProcessor implements ProcessorInterface
{
    private $redactor;

    public function __construct(MatchedRouteContextRedactor $redactor)
    {
        $this->redactor = $redactor;
    }

    public function __invoke(array $record)
    {
        $context = $this->redactor->redact($record['context'] ?? []);
        if ($context === null) {
            return $record;
        }

        $record['context'] = $context;
        return $record;
    }
}
