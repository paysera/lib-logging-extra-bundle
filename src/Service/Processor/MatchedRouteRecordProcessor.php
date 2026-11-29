<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\Service\Processor;

use Monolog\Processor\ProcessorInterface;
use Paysera\LoggingExtraBundle\Service\MatchedRouteContextRedactor;

if (class_exists('Monolog\LogRecord')) {
    final class MatchedRouteRecordProcessor implements ProcessorInterface
    {
        private $redactor;

        public function __construct(MatchedRouteContextRedactor $redactor)
        {
            $this->redactor = $redactor;
        }

        public function __invoke(\Monolog\LogRecord $record): \Monolog\LogRecord
        {
            $context = $this->redactor->redact($record->context);
            if ($context === null) {
                return $record;
            }

            return new \Monolog\LogRecord(
                $record->datetime,
                $record->channel,
                $record->level,
                $record->message,
                $context,
                $record->extra,
                $record->formatted
            );
        }
    }
} else {
    final class MatchedRouteRecordProcessor implements ProcessorInterface
    {
        private $redactor;

        public function __construct(MatchedRouteContextRedactor $redactor)
        {
            $this->redactor = $redactor;
        }

        /**
         * @param array $record
         * @return array
         */
        public function __invoke($record)
        {
            $context = $this->redactor->redact($record['context'] ?? []);
            if ($context === null) {
                return $record;
            }

            $record['context'] = $context;
            return $record;
        }
    }
}
