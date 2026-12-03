<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\Service;

final class MatchedRouteContextRedactor
{
    private const REQUEST_URI_KEY = 'request_uri';
    private const ROUTE_KEY = 'route';
    private const ROUTE_PARAMETERS_KEY = 'route_parameters';
    private const REDACTED = '[redacted]';
    private const QUERY_SEPARATOR = '?';
    private const ITEM_SEPARATOR = '&';
    private const VALUE_SEPARATOR = '=';
    private const SEGMENT_SEPARATOR = '/';
    private const LABEL_SEPARATOR = '.';
    private const RESERVED_PARAMETER_PREFIX = '_';
    private const PLAIN_BARE_ITEM = '~\A[A-Za-z_.\-]{1,40}\z~';
    private const ORIGIN_PATTERN = '~\A(?<scheme>[a-z][a-z0-9+.\-]*://|//(?=[^/]*@))(?:[^/]*@)?(?<host>[^/]*?)(?<port>:[0-9]*+)?(?<path>(?:/.*)?)\z~is';
    private const MINIMUM_ANYWHERE_VALUE_LENGTH = 4;
    private const PATH_KEPT_BYTES = '#[^A-Za-z0-9\-._~!$&\'()*+,;=:@]#';
    private const HOST_KEPT_BYTES = '#[^A-Za-z0-9\-._~!$&\'()*+,;=:@\[\]]#';
    private const ENCODED_BYTE_FORMAT = '%%%02X';
    private const PLACEHOLDER_FORMAT = '{%s}';
    private const MAXIMUM_VALUE_DEPTH = 32;
    private const RANGE_START = 0;
    private const RANGE_END = 1;
    private const RANGE_KEY = 2;
    private const RANGE_PRIORITY = 3;
    private const SEARCH_PREFIX_LENGTH = 8;

    public function redact(array $context): ?array
    {
        if (!$this->isMatchedRouteContext($context)) {
            return null;
        }

        $redacted = [];
        foreach ($context as $key => $value) {
            $redacted[$key] = $value;
        }
        $routeParameters = $redacted[self::ROUTE_PARAMETERS_KEY];
        $redacted[self::REQUEST_URI_KEY] = $this->redactRequestUri($redacted[self::REQUEST_URI_KEY], $routeParameters);
        $redacted[self::ROUTE_PARAMETERS_KEY] = $this->redactRouteParameters($routeParameters);

        return $redacted;
    }

    private function isMatchedRouteContext(array $context): bool
    {
        return is_string($context[self::REQUEST_URI_KEY] ?? null)
            && is_string($context[self::ROUTE_KEY] ?? null)
            && is_array($context[self::ROUTE_PARAMETERS_KEY] ?? null);
    }

    private function redactRequestUri(string $uri, array $routeParameters): string
    {
        $parts = explode(self::QUERY_SEPARATOR, $uri, 2);
        $location = $this->redactLocation($parts[0], $this->collectRouteValues($routeParameters));
        if (count($parts) === 1) {
            return $location;
        }

        $items = array_map([$this, 'redactQueryItem'], explode(self::ITEM_SEPARATOR, $parts[1]));

        return $location . self::QUERY_SEPARATOR . implode(self::ITEM_SEPARATOR, $items);
    }

    /**
     * @param array<string, string> $values
     */
    private function redactLocation(string $location, array $values): string
    {
        if (preg_match(self::ORIGIN_PATTERN, $location, $match) !== 1) {
            return $this->replaceSegmentValues($location, self::SEGMENT_SEPARATOR, self::PATH_KEPT_BYTES, $values);
        }

        return $match['scheme']
            . $this->replaceSegmentValues($match['host'], self::LABEL_SEPARATOR, self::HOST_KEPT_BYTES, $values)
            . $match['port']
            . $this->replaceSegmentValues($match['path'], self::SEGMENT_SEPARATOR, self::PATH_KEPT_BYTES, $values);
    }

    /**
     * @param array<string, string> $values
     */
    private function replaceSegmentValues(string $text, string $separator, string $keptBytes, array $values): string
    {
        $segments = explode($separator, $text);
        $decodedSegments = array_map('rawurldecode', $segments);
        $decodedText = implode($separator, $decodedSegments);
        $segmentStarts = $this->collectSegmentStarts($decodedSegments, $separator);
        $ranges = $this->collectValueRanges($decodedText, $decodedSegments, $segmentStarts, $values);
        if ($ranges === []) {
            return $text;
        }

        $replaced = [];
        $nextSegment = 0;
        foreach ($this->groupRangesBySegments($ranges, $segmentStarts) as [$first, $last, $runRanges]) {
            for (; $nextSegment < $first; ++$nextSegment) {
                $replaced[] = $segments[$nextSegment];
            }
            $runEnd = $segmentStarts[$last + 1] - strlen($separator);
            $replaced[] = $this->writeRun($decodedText, $segmentStarts[$first], $runEnd, $runRanges, $keptBytes);
            $nextSegment = $last + 1;
        }

        return implode($separator, array_merge($replaced, array_slice($segments, $nextSegment)));
    }

    /**
     * @param array<int, array{int, int, string}> $ranges
     * @param int[] $segmentStarts
     * @return array<int, array{int, int, array<int, array{int, int, string}>}>
     */
    private function groupRangesBySegments(array $ranges, array $segmentStarts): array
    {
        $runs = [];
        $segment = 0;
        foreach ($ranges as $range) {
            $segment = $this->advanceToSegment($segmentStarts, $segment, $range[self::RANGE_START]);
            $first = $segment;
            $segment = $this->advanceToSegment($segmentStarts, $segment, $range[self::RANGE_END] - 1);
            $lastRun = count($runs) - 1;
            if ($lastRun >= 0 && $runs[$lastRun][1] >= $first) {
                $runs[$lastRun][1] = $segment;
                $runs[$lastRun][2][] = $range;
                continue;
            }
            $runs[] = [$first, $segment, [$range]];
        }

        return $runs;
    }

    /**
     * @param int[] $segmentStarts
     */
    private function advanceToSegment(array $segmentStarts, int $segment, int $offset): int
    {
        while ($segmentStarts[$segment + 1] <= $offset) {
            ++$segment;
        }

        return $segment;
    }

    /**
     * @param array<int, array{int, int, string}> $ranges
     */
    private function writeRun(string $decodedText, int $runStart, int $runEnd, array $ranges, string $keptBytes): string
    {
        $text = '';
        $cursor = $runStart;
        foreach ($ranges as [$start, $end, $key]) {
            $text .= $this->encodeRest(substr($decodedText, $cursor, $start - $cursor), $keptBytes)
                . sprintf(self::PLACEHOLDER_FORMAT, $key);
            $cursor = $end;
        }

        return $text . $this->encodeRest(substr($decodedText, $cursor, $runEnd - $cursor), $keptBytes);
    }

    private function encodeRest(string $text, string $keptBytes): string
    {
        return preg_replace_callback(
            $keptBytes,
            static fn (array $byte): string => sprintf(self::ENCODED_BYTE_FORMAT, ord($byte[0])),
            $text
        );
    }

    /**
     * @param string[] $decodedSegments
     * @param int[] $segmentStarts
     * @param array<string, string> $values
     * @return array<int, array{int, int, string}>
     */
    private function collectValueRanges(string $decodedText, array $decodedSegments, array $segmentStarts, array $values): array
    {
        $ranges = [];
        $priority = 0;
        foreach ($values as $key => $value) {
            $valueRanges = strlen($value) >= self::MINIMUM_ANYWHERE_VALUE_LENGTH
                ? $this->findValueRanges($decodedText, $value)
                : $this->findWholeSegmentRanges($decodedSegments, $segmentStarts, $value);
            foreach ($valueRanges as $start => $end) {
                $ranges[] = [$start, $end, (string) $key, $priority];
            }
            ++$priority;
        }

        usort($ranges, static fn (array $first, array $second): int => [$first[self::RANGE_START], $first[self::RANGE_PRIORITY]]
                <=> [$second[self::RANGE_START], $second[self::RANGE_PRIORITY]]);

        return $this->mergeOverlappingRanges($ranges);
    }

    /**
     * @param string[] $decodedSegments
     * @param int[] $segmentStarts
     * @return array<int, int>
     */
    private function findWholeSegmentRanges(array $decodedSegments, array $segmentStarts, string $value): array
    {
        $ranges = [];
        foreach (array_keys($decodedSegments, $value, true) as $segment) {
            $ranges[$segmentStarts[$segment]] = $segmentStarts[$segment] + strlen($value);
        }

        return $ranges;
    }

    /**
     * @return array<int, int>
     */
    private function findValueRanges(string $decodedText, string $value): array
    {
        $ranges = [];
        $start = null;
        $end = 0;
        foreach ($this->findValueEnds($decodedText, $value) as $valueEnd) {
            $position = $valueEnd - strlen($value);
            if ($start !== null && $position >= $end) {
                $ranges[$start] = $end;
                $start = null;
            }
            $start = $start ?? $position;
            $end = $valueEnd;
        }
        if ($start !== null) {
            $ranges[$start] = $end;
        }

        return $ranges;
    }

    /**
     * @return int[]
     */
    private function findValueEnds(string $text, string $value): array
    {
        $firstPosition = strpos($text, substr($value, 0, self::SEARCH_PREFIX_LENGTH));
        if ($firstPosition === false) {
            return [];
        }

        $borders = $this->computeBorders($value);
        $valueLength = strlen($value);
        $textLength = strlen($text);
        $ends = [];
        $matched = 0;
        for ($index = $firstPosition; $index < $textLength; ++$index) {
            while ($matched > 0 && $text[$index] !== $value[$matched]) {
                $matched = $borders[$matched - 1];
            }
            if ($text[$index] === $value[$matched]) {
                ++$matched;
            }
            if ($matched === $valueLength) {
                $ends[] = $index + 1;
                $matched = $borders[$valueLength - 1];
            }
        }

        return $ends;
    }

    /**
     * @return int[]
     */
    private function computeBorders(string $value): array
    {
        $borders = [0];
        $border = 0;
        $valueLength = strlen($value);
        for ($index = 1; $index < $valueLength; ++$index) {
            while ($border > 0 && $value[$index] !== $value[$border]) {
                $border = $borders[$border - 1];
            }
            if ($value[$index] === $value[$border]) {
                ++$border;
            }
            $borders[] = $border;
        }

        return $borders;
    }

    /**
     * @param array<int, array{int, int, string, int}> $ranges
     * @return array<int, array{int, int, string}>
     */
    private function mergeOverlappingRanges(array $ranges): array
    {
        $merged = [];
        $current = null;
        foreach ($ranges as $range) {
            if ($current !== null && $range[self::RANGE_START] < $current[self::RANGE_END]) {
                $current[self::RANGE_END] = max($current[self::RANGE_END], $range[self::RANGE_END]);
                if ($range[self::RANGE_PRIORITY] < $current[self::RANGE_PRIORITY]) {
                    $current[self::RANGE_KEY] = $range[self::RANGE_KEY];
                    $current[self::RANGE_PRIORITY] = $range[self::RANGE_PRIORITY];
                }
                continue;
            }
            if ($current !== null) {
                $merged[] = array_slice($current, 0, 3);
            }
            $current = $range;
        }
        if ($current !== null) {
            $merged[] = array_slice($current, 0, 3);
        }

        return $merged;
    }

    /**
     * @param string[] $decodedSegments
     * @return int[]
     */
    private function collectSegmentStarts(array $decodedSegments, string $separator): array
    {
        $segmentStarts = [];
        $offset = 0;
        foreach ($decodedSegments as $decodedSegment) {
            $segmentStarts[] = $offset;
            $offset += strlen($decodedSegment) + strlen($separator);
        }
        $segmentStarts[] = $offset;

        return $segmentStarts;
    }

    /**
     * @return array<string, string>
     */
    private function collectRouteValues(array $routeParameters): array
    {
        $values = [];
        foreach ($routeParameters as $key => $value) {
            if ($this->isReserved((string) $key) || !(is_string($value) || is_int($value) || is_float($value))) {
                continue;
            }
            $stringValue = trim($this->toText($value), self::SEGMENT_SEPARATOR);
            if ($stringValue !== '') {
                $values[(string) $key] = $stringValue;
            }
        }

        $order = array_flip(array_keys($values));
        uksort($values, static function ($first, $second) use ($values, $order): int {
            $byLength = strlen($values[$second]) <=> strlen($values[$first]);

            return $byLength !== 0 ? $byLength : $order[$first] <=> $order[$second];
        });

        return $values;
    }

    /**
     * @param string|int|float $value
     */
    private function toText($value): string
    {
        return is_float($value) ? str_replace($this->decimalSeparatorAsPhp7WritesIt(), '.', (string) $value) : (string) $value;
    }

    private function decimalSeparatorAsPhp7WritesIt(): string
    {
        return substr(localeconv()['decimal_point'], 0, 1);
    }

    private function redactQueryItem(string $item): string
    {
        $pair = explode(self::VALUE_SEPARATOR, $item, 2);
        if (count($pair) === 1 || $pair[1] === '') {
            return $pair[0] === '' || preg_match(self::PLAIN_BARE_ITEM, $pair[0]) === 1 ? $item : self::REDACTED;
        }
        if ($this->isPaddingOnly($pair[1])) {
            return self::REDACTED;
        }

        return $pair[0] . self::VALUE_SEPARATOR . self::REDACTED;
    }

    private function isPaddingOnly(string $value): bool
    {
        return trim(rawurldecode($value), self::VALUE_SEPARATOR) === '';
    }

    private function redactRouteParameters(array $parameters): array
    {
        $redacted = [];
        foreach ($parameters as $key => $value) {
            $redacted[$key] = $this->isReserved((string) $key) ? $value : $this->redactValue($value);
        }

        return $redacted;
    }

    private function isReserved(string $key): bool
    {
        return strpos($key, self::RESERVED_PARAMETER_PREFIX) === 0;
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    private function redactValue($value, int $depth = 0)
    {
        if (is_array($value)) {
            if ($depth >= self::MAXIMUM_VALUE_DEPTH) {
                return self::REDACTED;
            }
            $redacted = [];
            foreach ($value as $key => $item) {
                $redacted[$key] = $this->redactValue($item, $depth + 1);
            }

            return $redacted;
        }

        return $value === null ? null : self::REDACTED;
    }
}
