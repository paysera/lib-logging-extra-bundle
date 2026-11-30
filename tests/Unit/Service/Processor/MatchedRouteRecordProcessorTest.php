<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\Tests\Unit\Service\Processor;

use Generator;
use Paysera\LoggingExtraBundle\Service\MatchedRouteContextRedactor;
use Paysera\LoggingExtraBundle\Service\Processor\MatchedRouteRecordProcessor;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\Request;

class MatchedRouteRecordProcessorTest extends TestCase
{
    private const HASH = 'Ab12Cd34Ef56Gh78Ij90';
    private const RESET_HASH = '0f3a9c2e-1b4d-4c5e-8f6a-7b8c9d0e1f2a';

    /**
     * @var MatchedRouteRecordProcessor
     */
    private $processor;

    protected function setUp(): void
    {
        $this->processor = new MatchedRouteRecordProcessor(new MatchedRouteContextRedactor());
    }

    /**
     * @dataProvider redactsQueryValuesDataProvider
     */
    public function testRedactsQueryValues(string $requestUri, string $expected): void
    {
        $this->assertSame($expected, $this->processContext(['request_uri' => $requestUri])['request_uri']);
    }

    public function redactsQueryValuesDataProvider(): Generator
    {
        yield 'A URI without a query stays' => [
            'https://shop.example.test/pay/confirm',
            'https://shop.example.test/pay/confirm',
        ];
        yield 'Values are replaced and names kept' => [
            'https://shop.example.test:8443/pay/confirm?order=A1B2&amount=10.50',
            'https://shop.example.test:8443/pay/confirm?order=[redacted]&amount=[redacted]',
        ];
        yield 'An empty value of a plain name stays empty' => [
            'https://shop.example.test/list?ref=&page=2',
            'https://shop.example.test/list?ref=&page=[redacted]',
        ];
        yield 'A value holding equals signs is replaced' => [
            'https://shop.example.test/search?expr=a=b=c',
            'https://shop.example.test/search?expr=[redacted]',
        ];
        yield 'A value holding a question mark is replaced up to the next item' => [
            'https://shop.example.test/login?next=/account?tab=cards&lang=en',
            'https://shop.example.test/login?next=[redacted]&lang=[redacted]',
        ];
        yield 'Array parameter names are kept' => [
            'https://shop.example.test/search?filter%5Bstatus%5D=open&ids[]=7',
            'https://shop.example.test/search?filter%5Bstatus%5D=[redacted]&ids[]=[redacted]',
        ];
        yield 'A bare word item stays' => [
            'https://shop.example.test/report?preview&debug_mode&v1.x-beta',
            'https://shop.example.test/report?preview&debug_mode&[redacted]',
        ];
        yield 'A bare item of 40 letters stays' => [
            'https://shop.example.test/p?' . str_repeat('a', 40),
            'https://shop.example.test/p?' . str_repeat('a', 40),
        ];
        yield 'A bare item of 41 letters is replaced' => [
            'https://shop.example.test/p?' . str_repeat('a', 41),
            'https://shop.example.test/p?[redacted]',
        ];
        yield 'A bare item with digits or encoding is replaced' => [
            'https://shop.example.test/p?abc123&x%20y&a.b_c-d',
            'https://shop.example.test/p?[redacted]&[redacted]&a.b_c-d',
        ];
        yield 'A bare item rebuilt with an empty value is replaced unless it is plain' => [
            'https://shop.example.test/p?abc123=&x%20y=&a.b_c-d=',
            'https://shop.example.test/p?[redacted]&[redacted]&a.b_c-d=',
        ];
        yield 'A bare token rebuilt with an empty value is replaced' => [
            'https://shop.example.test/confirm?' . self::HASH . '=',
            'https://shop.example.test/confirm?[redacted]',
        ];
        yield 'A bare base64 token with padding is replaced' => [
            'https://shop.example.test/pay?c2VjcmV0dG9rZW4xMjM0NTY3OA=%3D',
            'https://shop.example.test/pay?[redacted]',
        ];
        yield 'An item whose value is only padding is replaced' => [
            'https://shop.example.test/pay?ref=%3D&page=2',
            'https://shop.example.test/pay?[redacted]&page=[redacted]',
        ];
        yield 'A letters-only base64 token with padding is replaced' => [
            'https://shop.example.test/pay?abcdefghijklmnop==&abcdefgh=%3D',
            'https://shop.example.test/pay?[redacted]&[redacted]',
        ];
        yield 'Empty items and a trailing ampersand stay' => [
            'https://shop.example.test/p?a=1&&b=2&',
            'https://shop.example.test/p?a=[redacted]&&b=[redacted]&',
        ];
        yield 'An empty query stays' => [
            'https://shop.example.test/p?',
            'https://shop.example.test/p?',
        ];
        yield 'An at sign in the path stays' => [
            'https://shop.example.test/users/me@example.test?a=1',
            'https://shop.example.test/users/me@example.test?a=[redacted]',
        ];
        yield 'Path segments stay without route parameters' => [
            'https://shop.example.test/pay/' . self::HASH . '/status?lang=en',
            'https://shop.example.test/pay/' . self::HASH . '/status?lang=[redacted]',
        ];
        yield 'User and password are removed from the authority' => [
            'https://user:secret@shop.example.test:8443/pay?a=1',
            'https://shop.example.test:8443/pay?a=[redacted]',
        ];
        yield 'User and password are removed from a scheme-relative authority' => [
            '//user:' . 'secret@shop.example.test:8443/pay/confirm?a=1',
            '//shop.example.test:8443/pay/confirm?a=[redacted]',
        ];
        yield 'A scheme-relative path without a user stays a path' => [
            '//12345/view?a=1',
            '//12345/view?a=[redacted]',
        ];
        yield 'A named item whose value holds more than padding keeps its name' => [
            'https://shop.example.test/pay?x=abcdefgh=%3D',
            'https://shop.example.test/pay?x=[redacted]',
        ];
        yield 'A user without a password is removed from the authority' => [
            'https://shop@shop.example.test',
            'https://shop.example.test',
        ];
    }

    public function testRedactsABareQueryItemAsGetUriRebuildsIt(): void
    {
        $requestUri = Request::create('/test?sample1234')->getUri();

        $redactedUri = $this->processContext(['request_uri' => $requestUri])['request_uri'];

        $this->assertSame('http://localhost/test?[redacted]', $redactedUri);
        $this->assertStringNotContainsString('sample1234', $redactedUri);
    }

    /**
     * @dataProvider replacesRouteParameterValuesInPathDataProvider
     */
    public function testReplacesRouteParameterValuesInPath(
        string $requestUri,
        array $routeParameters,
        string $expected
    ): void {
        $context = $this->processContext(['request_uri' => $requestUri, 'route_parameters' => $routeParameters]);

        $this->assertSame($expected, $context['request_uri']);
    }

    public function replacesRouteParameterValuesInPathDataProvider(): Generator
    {
        yield 'A whole segment becomes its key' => [
            'https://bank.example.test/password-reset-requests/' . self::RESET_HASH . '/reset',
            ['_route' => 'password_reset_request_reset', 'hash' => self::RESET_HASH],
            'https://bank.example.test/password-reset-requests/{hash}/reset',
        ];
        yield 'A run of segments becomes its key' => [
            'https://bank.example.test/en/reset-password/reset/' . self::RESET_HASH . '?code=123456',
            ['_locale' => 'en', 'pattern' => 'reset/' . self::RESET_HASH],
            'https://bank.example.test/en/reset-password/{pattern}?code=[redacted]',
        ];
        yield 'A run sent with an encoded slash becomes its key' => [
            'https://bank.example.test/en/reset-password/reset%2F' . self::RESET_HASH,
            ['pattern' => 'reset/' . self::RESET_HASH],
            'https://bank.example.test/en/reset-password/{pattern}',
        ];
        yield 'A value that starts with a slash becomes its key' => [
            'https://bank.example.test/dashboard/transfers/' . self::RESET_HASH,
            ['pattern' => '/transfers/' . self::RESET_HASH],
            'https://bank.example.test/dashboard/{pattern}',
        ];
        yield 'A value that ends with a slash becomes its key' => [
            'https://bank.example.test/files/' . self::RESET_HASH . '/',
            ['pattern' => self::RESET_HASH . '/'],
            'https://bank.example.test/files/{pattern}/',
        ];
        yield 'A value inside a longer segment becomes its key' => [
            'https://cdn.example.test/avatar/12345.jpg',
            ['userId' => '12345'],
            'https://cdn.example.test/avatar/{userId}.jpg',
        ];
        yield 'A value inside a segment is replaced at every occurrence' => [
            'https://cdn.example.test/' . self::HASH . '-' . self::HASH . '/x' . self::HASH,
            ['token' => self::HASH],
            'https://cdn.example.test/{token}-{token}/x{token}',
        ];
        yield 'A run that starts and ends inside segments becomes its key' => [
            'https://cdn.example.test/pre-abcd/efgh-post/tail',
            ['pattern' => 'abcd/efgh'],
            'https://cdn.example.test/pre-{pattern}-post/tail',
        ];
        yield 'Every segment holding the value is replaced' => [
            'https://bank.example.test/' . self::HASH . '/copy/' . self::HASH,
            ['hash' => self::HASH],
            'https://bank.example.test/{hash}/copy/{hash}',
        ];
        yield 'The longest value is replaced first' => [
            'https://bank.example.test/orders/12345678/items/1234',
            ['item' => '1234', 'order' => '12345678'],
            'https://bank.example.test/orders/{order}/items/{item}',
        ];
        yield 'A value of four characters is replaced' => [
            'https://bank.example.test/codes/abcd',
            ['code' => 'abcd'],
            'https://bank.example.test/codes/{code}',
        ];
        yield 'A value shorter than four characters stays' => [
            'https://bank.example.test/codes/abc',
            ['code' => 'abc'],
            'https://bank.example.test/codes/abc',
        ];
        yield 'A value of three characters after the slash trim stays' => [
            'https://bank.example.test/codes/abc/',
            ['code' => '/abc/'],
            'https://bank.example.test/codes/abc/',
        ];
        yield 'A numeric value of four digits is replaced' => [
            'https://bank.example.test/users/2024/cards',
            ['userId' => 2024],
            'https://bank.example.test/users/{userId}/cards',
        ];
        yield 'A value sent encoded by rawurlencode is replaced' => [
            'https://bank.example.test/clients/' . rawurlencode('John Smith+Co') . '/view',
            ['name' => 'John Smith+Co'],
            'https://bank.example.test/clients/{name}/view',
        ];
        yield 'A value sent with a raw plus and an encoded space is replaced' => [
            'https://bank.example.test/clients/John%20Smith+Co/view',
            ['name' => 'John Smith+Co'],
            'https://bank.example.test/clients/{name}/view',
        ];
        yield 'An encoded value inside a longer segment is replaced' => [
            'https://bank.example.test/files/report%20' . self::HASH . '.pdf',
            ['file' => self::HASH],
            'https://bank.example.test/files/report%20{file}.pdf',
        ];
        yield 'Text around a value is written encoded' => [
            'https://bank.example.test/x/%FF%0A' . self::HASH . '%0D%3Fq%3Dx.jpg',
            ['hash' => self::HASH],
            'https://bank.example.test/x/%FF%0A{hash}%0D%3Fq%3Dx.jpg',
        ];
        yield 'Overlapping values are replaced as one run named by the longer value' => [
            'https://bank.example.test/abcdef1234ghij/end',
            ['first' => 'abcdef1234', 'second' => '1234ghij'],
            'https://bank.example.test/{first}/end',
        ];
        yield 'Overlapping occurrences of one value are replaced as one run' => [
            'https://bank.example.test/codes/abababab',
            ['code' => 'ababab'],
            'https://bank.example.test/codes/{code}',
        ];
        yield 'A repeat that starts inside a partial match is found' => [
            'https://bank.example.test/x/aabaaaba',
            ['v' => 'aaba'],
            'https://bank.example.test/x/{v}{v}',
        ];
        yield 'A repeat found through a shorter border of the value is replaced' => [
            'https://bank.example.test/x/aabaaabaaa',
            ['v' => 'aabaaa'],
            'https://bank.example.test/x/{v}',
        ];
        yield 'A border that needs a second fallback is computed' => [
            'https://bank.example.test/x/bbbabba',
            ['v' => 'bbba'],
            'https://bank.example.test/x/{v}bba',
        ];
        yield 'A scan that needs a second fallback finds no false repeat' => [
            'https://bank.example.test/x/bbbbabb',
            ['v' => 'bbbb'],
            'https://bank.example.test/x/{v}abb',
        ];
        yield 'Overlapping values of equal length become the key given first' => [
            'https://bank.example.test/f/abcdefghij',
            ['z' => 'zzzzzz', 'a' => 'abcdefg', 'b' => 'defghij'],
            'https://bank.example.test/f/{a}',
        ];
        yield 'A value inside another value is covered by the longer one' => [
            'https://bank.example.test/x/' . self::HASH,
            ['hash' => self::HASH, 'part' => substr(self::HASH, 4, 6)],
            'https://bank.example.test/x/{hash}',
        ];
        yield 'Segments without the value keep their encoding' => [
            'https://bank.example.test/a%20b/' . self::HASH,
            ['hash' => self::HASH],
            'https://bank.example.test/a%20b/{hash}',
        ];
        yield 'A reserved value stays' => [
            'https://bank.example.test/en/payments/list',
            ['_locale' => 'en', '_route' => 'payments'],
            'https://bank.example.test/en/payments/list',
        ];
        yield 'The host stays when it equals a value' => [
            'https://bank.example.test/bank.example.test',
            ['host' => 'bank.example.test'],
            'https://bank.example.test/{host}',
        ];
        yield 'Array and null values are not matched' => [
            'https://bank.example.test/items/' . self::HASH,
            ['list' => [self::HASH], 'none' => null],
            'https://bank.example.test/items/' . self::HASH,
        ];
        yield 'A relative URI has its path value and query value replaced' => [
            '/orders/' . self::HASH . '?ref=abc',
            ['order' => self::HASH],
            '/orders/{order}?ref=[redacted]',
        ];
        yield 'A query value equal to a route value is redacted in the query' => [
            'https://bank.example.test/orders/' . self::HASH . '?again=' . self::HASH,
            ['order' => self::HASH],
            'https://bank.example.test/orders/{order}?again=[redacted]',
        ];
    }

    public function testFindsRepeatingValuesInTimeLinearInThePathLength(): void
    {
        $shortValue = str_repeat('a', 96000);
        $longValue = str_repeat('a', 288000);

        $startedAt = $this->readProcessorSeconds();
        $context = $this->processContext([
            'request_uri' => 'https://bank.example.test/users/' . $shortValue . '/documents/' . $longValue,
            'route_parameters' => ['a' => $shortValue, 'b' => $longValue],
        ]);
        $elapsedSeconds = $this->readProcessorSeconds() - $startedAt;

        $this->assertSame('https://bank.example.test/users/{a}/documents/{b}', $context['request_uri']);
        $this->assertLessThan(1.5, $elapsedSeconds);
    }

    private function readProcessorSeconds(): float
    {
        $usage = getrusage();

        return $usage['ru_utime.tv_sec'] + $usage['ru_utime.tv_usec'] / 1000000;
    }

    public function testRedactsRouteParameterValuesKeepingReservedOnes(): void
    {
        $context = $this->processContext([
            'request_uri' => 'https://bank.example.test/x',
            'route_parameters' => [
                '_route' => 'payment_view',
                '_controller' => 'App\\Controller::view',
                '_locale' => 'en',
                'id' => '42',
                'hash' => self::HASH,
                'none' => null,
                'filters' => ['status' => 'open', 'ids' => [7, 8], 'empty' => null],
                'object' => new stdClass(),
                7 => 'numeric-key',
            ],
        ]);

        $this->assertSame([
            '_route' => 'payment_view',
            '_controller' => 'App\\Controller::view',
            '_locale' => 'en',
            'id' => '[redacted]',
            'hash' => '[redacted]',
            'none' => null,
            'filters' => ['status' => '[redacted]', 'ids' => ['[redacted]', '[redacted]'], 'empty' => null],
            'object' => '[redacted]',
            7 => '[redacted]',
        ], $context['route_parameters']);
    }

    public function testRedactsASelfReferencingParameterArray(): void
    {
        $routeParameters = ['hash' => self::HASH];
        $routeParameters['self'] = &$routeParameters;

        $context = $this->processContext(['request_uri' => '/x/' . self::HASH, 'route_parameters' => $routeParameters]);

        $this->assertSame('/x/{hash}', $context['request_uri']);
        $this->assertSame('[redacted]', $context['route_parameters']['hash']);
        $this->assertStringNotContainsString(self::HASH, json_encode($context['route_parameters'], JSON_PARTIAL_OUTPUT_ON_ERROR));
    }

    public function testRedactsReservedKeysOnlyAtTopLevel(): void
    {
        $context = $this->processContext([
            'request_uri' => 'https://bank.example.test/x',
            'route_parameters' => ['nested' => ['_route' => 'kept-name']],
        ]);

        $this->assertSame(['nested' => ['_route' => '[redacted]']], $context['route_parameters']);
    }

    public function testRewritesPathAndRedactsRouteParametersOfOneRecord(): void
    {
        $context = $this->processContext([
            'route' => 'avatar',
            'route_parameters' => ['_route' => 'avatar', 'userId' => '12345', 'size' => 'large'],
            'request_uri' => 'https://cdn.example.test/avatar/12345.jpg?size=large&sample1234=',
            'method' => 'GET',
        ]);

        $this->assertSame([
            'route' => 'avatar',
            'route_parameters' => ['_route' => 'avatar', 'userId' => '[redacted]', 'size' => '[redacted]'],
            'request_uri' => 'https://cdn.example.test/avatar/{userId}.jpg?size=[redacted]&[redacted]',
            'method' => 'GET',
        ], $context);
        $this->assertStringNotContainsString('12345', json_encode($context));
        $this->assertStringNotContainsString('sample1234', json_encode($context));
    }

    public function testLeavesTheCallersReferencedValuesUntouched(): void
    {
        $hash = self::HASH;
        $routeParameters = ['hash' => &$hash];

        $this->processContext(['request_uri' => '/x/' . self::HASH, 'route_parameters' => $routeParameters]);

        $this->assertSame(self::HASH, $hash);
    }

    public function testLeavesTheCallersReferencedTopLevelValuesUntouched(): void
    {
        $requestUri = '/x/' . self::HASH . '?a=1';
        $routeParameters = ['hash' => self::HASH];
        $context = ['request_uri' => &$requestUri, 'route_parameters' => &$routeParameters];

        $redacted = $this->processContext($context);

        $this->assertSame('/x/{hash}?a=[redacted]', $redacted['request_uri']);
        $this->assertSame('/x/' . self::HASH . '?a=1', $requestUri);
        $this->assertSame(['hash' => self::HASH], $routeParameters);
    }

    /**
     * @dataProvider leavesRecordUntouchedDataProvider
     */
    public function testLeavesRecordUntouched(array $context): void
    {
        $record = $this->buildLogRecord(['message' => 'Matched route "x".', 'context' => $context]);

        $this->assertSame($record, ($this->processor)($record));
    }

    public function leavesRecordUntouchedDataProvider(): Generator
    {
        yield 'Route parameters stay without a request URI' => [['route_parameters' => ['hash' => self::HASH]]];
        yield 'Route parameters stay when the request URI is not a string' => [
            ['request_uri' => null, 'route_parameters' => ['hash' => self::HASH]],
        ];
        yield 'A record without context stays' => [[]];
    }

    public function testRedactsRouteParametersThatAreNotAnArray(): void
    {
        $context = $this->processContext([
            'request_uri' => '/orders/' . self::HASH . '?a=1',
            'route_parameters' => self::HASH,
        ]);

        $this->assertSame('/orders/' . self::HASH . '?a=[redacted]', $context['request_uri']);
        $this->assertSame('[redacted]', $context['route_parameters']);
    }

    public function testKeepsNullRouteParameters(): void
    {
        $context = $this->processContext(['request_uri' => '/p?a=1', 'route_parameters' => null]);

        $this->assertSame(['request_uri' => '/p?a=[redacted]', 'route_parameters' => null], $context);
    }

    public function testKeepsMessageExtraAndOtherContextOfAnyRecord(): void
    {
        $record = ($this->processor)($this->buildLogRecord([
            'channel' => 'app',
            'message' => 'Any message',
            'context' => ['request_uri' => '/p?a=1', 'other' => 'kept'],
            'extra' => ['existing' => 'kept'],
        ]));

        $this->assertSame('Any message', $record['message']);
        $this->assertSame('app', $record['channel']);
        $this->assertSame(['existing' => 'kept'], $record['extra']);
        $this->assertSame(
            ['request_uri' => '/p?a=[redacted]', 'other' => 'kept'],
            $record['context']
        );
    }

    private function processContext(array $context): array
    {
        $record = ($this->processor)($this->buildLogRecord([
            'channel' => 'request',
            'message' => 'Matched route "{route}".',
            'context' => $context,
        ]));

        return $record['context'];
    }

    private function buildLogRecord(array $overrides): array
    {
        return array_merge([
            'message' => 'test message',
            'context' => [],
            'level' => 200,
            'level_name' => 'INFO',
            'channel' => 'test',
            'datetime' => new \DateTimeImmutable(),
            'extra' => [],
        ], $overrides);
    }
}
