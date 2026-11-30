<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\Service;

final class MatchedRouteContextRedactor
{
    private const REQUEST_URI_KEY = 'request_uri';
    private const ROUTE_PARAMETERS_KEY = 'route_parameters';
    private const REDACTED = '[redacted]';
    private const QUERY_SEPARATOR = '?';
    private const ITEM_SEPARATOR = '&';
    private const VALUE_SEPARATOR = '=';
    private const SEGMENT_SEPARATOR = '/';
    private const RESERVED_PARAMETER_PREFIX = '_';
    private const PLAIN_BARE_ITEM = '~\A[A-Za-z_.\-]{1,40}\z~';
    private const ORIGIN_PATTERN = '~\A(?<scheme>[a-z][a-z0-9+.\-]*://|//(?=[^/]*@))(?:[^/]*@)?(?<host>[^/]*)(?<path>.*)\z~is';
    private const MINIMUM_PATH_VALUE_LENGTH = 4;
    private const PLACEHOLDER_FORMAT = '{%s}';
    private const MAXIMUM_VALUE_DEPTH = 32;
    private const RANGE_START = 0;
    private const RANGE_END = 1;
    private const RANGE_KEY = 2;
    private const RANGE_PRIORITY = 3;
    private const SEARCH_PREFIX_LENGTH = 8;

    public function redact(array $context): ?array
    {
        $requestUri = $context[self::REQUEST_URI_KEY] ?? null;
        if (!is_string($requestUri)) {
            return null;
        }

        $routeParameters = $context[self::ROUTE_PARAMETERS_KEY] ?? null;
        $redacted = [];
        foreach ($context as $key => $value) {
            $redacted[$key] = $value;
        }
        $pathParameters = is_array($routeParameters) ? $routeParameters : [];
        $redacted[self::REQUEST_URI_KEY] = $this->redactRequestUri($requestUri, $pathParameters);

        if (array_key_exists(self::ROUTE_PARAMETERS_KEY, $context)) {
            $redacted[self::ROUTE_PARAMETERS_KEY] = is_array($routeParameters)
                ? $this->redactRouteParameters($routeParameters)
                : $this->redactValue($routeParameters);
        }

        return $redacted;
    }

    private function redactRequestUri(string $uri, array $routeParameters): string
    {
        $parts = explode(self::QUERY_SEPARATOR, $uri, 2);
        $location = $this->redactLocation($parts[0], $routeParameters);
        if (count($parts) === 1) {
            return $location;
        }

        $items = array_map([$this, 'redactQueryItem'], explode(self::ITEM_SEPARATOR, $parts[1]));

        return $location . self::QUERY_SEPARATOR . implode(self::ITEM_SEPARATOR, $items);
    }

    private function redactLocation(string $location, array $routeParameters): string
    {
        if (preg_match(self::ORIGIN_PATTERN, $location, $match) !== 1) {
            return $this->replacePathValues($location, $routeParameters);
        }

        return $match['scheme'] . $match['host'] . $this->replacePathValues($match['path'], $routeParameters);
    }

    private function replacePathValues(string $path, array $routeParameters): string
    {
        $segments = explode(self::SEGMENT_SEPARATOR, $path);
        $decodedSegments = array_map('rawurldecode', $segments);
        $decodedPath = implode(self::SEGMENT_SEPARATOR, $decodedSegments);
        $ranges = $this->collectValueRanges($decodedPath, $this->collectPathValues($routeParameters));
        if ($ranges === []) {
            return $path;
        }

        $segmentStarts = $this->collectSegmentStarts($decodedSegments);
        $replaced = [];
        $nextSegment = 0;
        foreach ($this->groupRangesBySegments($ranges, $segmentStarts) as [$first, $last, $runRanges]) {
            for (; $nextSegment < $first; ++$nextSegment) {
                $replaced[] = $segments[$nextSegment];
            }
            $runEnd = $segmentStarts[$last + 1] - strlen(self::SEGMENT_SEPARATOR);
            $replaced[] = $this->writeRun($decodedPath, $segmentStarts[$first], $runEnd, $runRanges);
            $nextSegment = $last + 1;
        }

        return implode(self::SEGMENT_SEPARATOR, array_merge($replaced, array_slice($segments, $nextSegment)));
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
    private function writeRun(string $decodedPath, int $runStart, int $runEnd, array $ranges): string
    {
        $text = '';
        $cursor = $runStart;
        foreach ($ranges as [$start, $end, $key]) {
            $text .= rawurlencode(substr($decodedPath, $cursor, $start - $cursor)) . sprintf(self::PLACEHOLDER_FORMAT, $key);
            $cursor = $end;
        }

        return $text . rawurlencode(substr($decodedPath, $cursor, $runEnd - $cursor));
    }

    /**
     * @param array<string, string> $values
     * @return array<int, array{int, int, string}>
     */
    private function collectValueRanges(string $decodedPath, array $values): array
    {
        $ranges = [];
        $priority = 0;
        foreach ($values as $key => $value) {
            foreach ($this->findValueRanges($decodedPath, $value) as $start => $end) {
                $ranges[] = [$start, $end, (string) $key, $priority];
            }
            ++$priority;
        }

        usort($ranges, static function (array $first, array $second): int {
            return [$first[self::RANGE_START], $first[self::RANGE_PRIORITY]]
                <=> [$second[self::RANGE_START], $second[self::RANGE_PRIORITY]];
        });

        return $this->mergeOverlappingRanges($ranges);
    }

    /**
     * @return array<int, int>
     */
    private function findValueRanges(string $decodedPath, string $value): array
    {
        $ranges = [];
        $start = null;
        $end = 0;
        foreach ($this->findValueEnds($decodedPath, $value) as $valueEnd) {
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
    private function collectSegmentStarts(array $decodedSegments): array
    {
        $segmentStarts = [];
        $offset = 0;
        foreach ($decodedSegments as $decodedSegment) {
            $segmentStarts[] = $offset;
            $offset += strlen($decodedSegment) + strlen(self::SEGMENT_SEPARATOR);
        }
        $segmentStarts[] = $offset;

        return $segmentStarts;
    }

    /**
     * @return array<string, string>
     */
    private function collectPathValues(array $routeParameters): array
    {
        $values = [];
        foreach ($routeParameters as $key => $value) {
            if ($this->isReserved((string) $key) || !(is_string($value) || is_int($value) || is_float($value))) {
                continue;
            }
            $stringValue = trim((string) $value, self::SEGMENT_SEPARATOR);
            if (strlen($stringValue) >= self::MINIMUM_PATH_VALUE_LENGTH) {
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
