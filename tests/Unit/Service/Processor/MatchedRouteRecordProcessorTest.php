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
        $this->assertSame($expected, $this->processMatchedRoute($requestUri, [])['request_uri']);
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

        $redactedUri = $this->processMatchedRoute($requestUri, [])['request_uri'];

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
        $this->assertSame($expected, $this->processMatchedRoute($requestUri, $routeParameters)['request_uri']);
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
        yield 'A value of three characters is replaced as a whole segment' => [
            'https://bank.example.test/codes/abc',
            ['code' => 'abc'],
            'https://bank.example.test/codes/{code}',
        ];
        yield 'A value of three characters after the slash trim is replaced as a whole segment' => [
            'https://bank.example.test/codes/abc/',
            ['code' => '/abc/'],
            'https://bank.example.test/codes/{code}/',
        ];
        yield 'A value of three digits is replaced as a whole segment' => [
            'https://bank.example.test/cards/123',
            ['id' => '123'],
            'https://bank.example.test/cards/{id}',
        ];
        yield 'A value of four digits is replaced inside a segment' => [
            'https://bank.example.test/cards/x1234y',
            ['id' => '1234'],
            'https://bank.example.test/cards/x{id}y',
        ];
        yield 'A value of one character inside a segment stays' => [
            'https://bank.example.test/v1/items/a1b',
            ['x' => '1'],
            'https://bank.example.test/v1/items/a1b',
        ];
        yield 'A zero is replaced as a whole segment' => [
            'https://bank.example.test/page/0',
            ['page' => 0],
            'https://bank.example.test/page/{page}',
        ];
        yield 'A short value is compared with the decoded segment' => [
            'https://bank.example.test/tags/a%20b',
            ['tag' => 'a b'],
            'https://bank.example.test/tags/{tag}',
        ];
        yield 'Every whole segment equal to a short value is replaced' => [
            'https://bank.example.test/42/copy/42/x42',
            ['id' => '42'],
            'https://bank.example.test/{id}/copy/{id}/x42',
        ];
        yield 'An empty value counts for nothing' => [
            'https://bank.example.test/a//b/',
            ['empty' => '', 'slash' => '/'],
            'https://bank.example.test/a//b/',
        ];
        yield 'A short whole segment inside a longer value is covered by the longer one' => [
            'https://bank.example.test/ab/cdef',
            ['short' => 'ab', 'long' => 'ab/cdef'],
            'https://bank.example.test/{long}',
        ];
        yield 'Equal short values become the key given first' => [
            'https://bank.example.test/x/12',
            ['first' => '12', 'second' => '12'],
            'https://bank.example.test/x/{first}',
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
        yield 'Text around a value is encoded only where a segment needs it' => [
            'https://bank.example.test/x/%FF%0A' . self::HASH . '%0D%3Fq%3Dx.jpg',
            ['hash' => self::HASH],
            'https://bank.example.test/x/%FF%0A{hash}%0D%3Fq=x.jpg',
        ];
        yield 'The rest of a segment keeps a comma' => [
            'https://bank.example.test/users/12345,x',
            ['id' => '12345'],
            'https://bank.example.test/users/{id},x',
        ];
        yield 'The rest of a segment keeps unreserved and sub-delimiter characters' => [
            "https://bank.example.test/users/12345-._~!$&'()*+,;=:@",
            ['id' => '12345'],
            "https://bank.example.test/users/{id}-._~!$&'()*+,;=:@",
        ];
        yield 'A space in the rest of a segment is encoded' => [
            'https://bank.example.test/users/12345%20x',
            ['id' => '12345'],
            'https://bank.example.test/users/{id}%20x',
        ];
        yield 'An encoded slash in the rest of a segment stays encoded' => [
            'https://bank.example.test/users/12345%2Fx',
            ['id' => '12345'],
            'https://bank.example.test/users/{id}%2Fx',
        ];
        yield 'A percent sign, question mark and hash in the rest of a segment are encoded' => [
            'https://bank.example.test/users/12345%25%3F%23',
            ['id' => '12345'],
            'https://bank.example.test/users/{id}%25%3F%23',
        ];
        yield 'The rest of a segment is encoded in uppercase' => [
            'https://bank.example.test/users/12345%c3%a9',
            ['id' => '12345'],
            'https://bank.example.test/users/{id}%C3%A9',
        ];
        yield 'A segment without a value keeps its raw form' => [
            'https://bank.example.test/a,b%2c%7e/12345',
            ['id' => '12345'],
            'https://bank.example.test/a,b%2c%7e/{id}',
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
        yield 'A value equal to the host is replaced in the host and the path' => [
            'https://bank.example.test/bank.example.test',
            ['host' => 'bank.example.test'],
            'https://{host}/{host}',
        ];
        yield 'A host value is replaced' => [
            'https://acme-corp.example.com/users/12345',
            ['tenant' => 'acme-corp', 'id' => '12345'],
            'https://{tenant}.example.com/users/{id}',
        ];
        yield 'A host value is replaced and the port stays' => [
            'https://acme-corp.example.com:8443/users/12345?a=1',
            ['tenant' => 'acme-corp', 'id' => '12345'],
            'https://{tenant}.example.com:8443/users/{id}?a=[redacted]',
        ];
        yield 'A host without a value stays byte for byte' => [
            'https://Shop-01.Ex%41mple.TEST:8443/users/12345',
            ['id' => '12345'],
            'https://Shop-01.Ex%41mple.TEST:8443/users/{id}',
        ];
        yield 'A short host value is replaced as a whole label' => [
            'https://eu.example.test/x',
            ['region' => 'eu'],
            'https://{region}.example.test/x',
        ];
        yield 'A short value inside a host label stays' => [
            'https://eu1.example.test/x',
            ['n' => '1'],
            'https://eu1.example.test/x',
        ];
        yield 'A port equal to a value stays' => [
            'https://shop.example.test:8443/x',
            ['port' => '8443'],
            'https://shop.example.test:8443/x',
        ];
        yield 'A host value spanning labels is replaced as one run' => [
            'https://acme.corp.example.com/x',
            ['tenant' => 'acme.corp'],
            'https://{tenant}.example.com/x',
        ];
        yield 'An IPv6 host and its port stay' => [
            'https://[fd00::1]:8443/users/12345',
            ['id' => '12345'],
            'https://[fd00::1]:8443/users/{id}',
        ];
        yield 'Brackets in the rest of a path segment stay encoded' => [
            'https://bank.example.test/users/12345%5Bx%5D',
            ['id' => '12345'],
            'https://bank.example.test/users/{id}%5Bx%5D',
        ];
        yield 'A host value inside an IPv6 host keeps its brackets' => [
            'https://[fd00::abcd]:8443/x',
            ['zone' => 'fd00::abcd'],
            'https://[{zone}]:8443/x',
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
        $context = $this->processMatchedRoute(
            'https://bank.example.test/users/' . $shortValue . '/documents/' . $longValue,
            ['a' => $shortValue, 'b' => $longValue]
        );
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
        $context = $this->processMatchedRoute('https://bank.example.test/x', [
            '_route' => 'payment_view',
            '_controller' => 'App\\Controller::view',
            '_locale' => 'en',
            'id' => '42',
            'hash' => self::HASH,
            'none' => null,
            'filters' => ['status' => 'open', 'ids' => [7, 8], 'empty' => null],
            'object' => new stdClass(),
            7 => 'numeric-key',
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

        $context = $this->processMatchedRoute('/x/' . self::HASH, $routeParameters);

        $this->assertSame('/x/{hash}', $context['request_uri']);
        $this->assertSame('[redacted]', $context['route_parameters']['hash']);
        $this->assertStringNotContainsString(self::HASH, json_encode($context['route_parameters'], JSON_PARTIAL_OUTPUT_ON_ERROR));
    }

    public function testRedactsReservedKeysOnlyAtTopLevel(): void
    {
        $context = $this->processMatchedRoute('https://bank.example.test/x', ['nested' => ['_route' => 'kept-name']]);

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

        $this->processMatchedRoute('/x/' . self::HASH, $routeParameters);

        $this->assertSame(self::HASH, $hash);
    }

    public function testLeavesTheCallersReferencedTopLevelValuesUntouched(): void
    {
        $requestUri = '/x/' . self::HASH . '?a=1';
        $routeParameters = ['hash' => self::HASH];
        $context = ['request_uri' => &$requestUri, 'route' => 'some_route', 'route_parameters' => &$routeParameters];

        $redacted = $this->processContext($context);

        $this->assertSame('/x/{hash}?a=[redacted]', $redacted['request_uri']);
        $this->assertSame('/x/' . self::HASH . '?a=1', $requestUri);
        $this->assertSame(['hash' => self::HASH], $routeParameters);
    }

    /**
     * @dataProvider decimalSeparatorLocalesDataProvider
     */
    public function testReplacesAFloatValueUnderALocaleWithAnotherDecimalSeparator(array $locales): void
    {
        $previousLocale = setlocale(LC_NUMERIC, '0');
        if (setlocale(LC_NUMERIC, $locales) === false) {
            $this->markTestSkipped('None of these locales is installed: ' . implode(', ', $locales));
        }

        try {
            $requestUri = $this->processMatchedRoute('/rates/12.75/apply', ['rate' => 12.75])['request_uri'];
        } finally {
            setlocale(LC_NUMERIC, $previousLocale);
        }

        $this->assertSame('/rates/{rate}/apply', $requestUri);
    }

    public function decimalSeparatorLocalesDataProvider(): Generator
    {
        yield 'A decimal comma' => [['lt_LT.UTF-8', 'lt_LT.utf8', 'de_DE.UTF-8', 'de_DE.utf8']];
        yield 'A decimal separator of two bytes' => [['ps_AF.UTF-8', 'ps_AF.utf8']];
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
        yield 'Route parameters stay without a request URI' => [
            ['route' => 'order', 'route_parameters' => ['hash' => self::HASH]],
        ];
        yield 'Route parameters stay when the request URI is not a string' => [
            ['request_uri' => null, 'route' => 'order', 'route_parameters' => ['hash' => self::HASH]],
        ];
        yield 'A request URI without a route stays' => [
            ['request_uri' => '/orders/' . self::HASH . '?a=1', 'route_parameters' => ['hash' => self::HASH]],
        ];
        yield 'A route that is not a string leaves the record as it is' => [
            ['request_uri' => '/orders/' . self::HASH . '?a=1', 'route' => null, 'route_parameters' => ['hash' => self::HASH]],
        ];
        yield 'A route given as an array leaves the record as it is' => [
            ['request_uri' => '/orders/' . self::HASH . '?a=1', 'route' => ['order'], 'route_parameters' => ['hash' => self::HASH]],
        ];
        yield 'A request URI without route parameters stays' => [
            ['request_uri' => '/orders/' . self::HASH . '?a=1', 'route' => 'order'],
        ];
        yield 'Route parameters that are not an array leave the record as it is' => [
            ['request_uri' => '/orders/' . self::HASH . '?a=1', 'route' => 'order', 'route_parameters' => self::HASH],
        ];
        yield 'Null route parameters leave the record as it is' => [
            ['request_uri' => '/p?a=1', 'route' => 'order', 'route_parameters' => null],
        ];
        yield 'An application record with only a request URI stays' => [
            ['request_uri' => 'https://x.com/search?q=hello&page=2'],
        ];
        yield 'A record without context stays' => [[]];
    }

    public function testKeepsMessageExtraAndOtherContextOfAnyRecord(): void
    {
        $record = ($this->processor)($this->buildLogRecord([
            'channel' => 'app',
            'message' => 'Any message',
            'context' => ['request_uri' => '/p?a=1', 'route' => 'p', 'route_parameters' => [], 'other' => 'kept'],
            'extra' => ['existing' => 'kept'],
        ]));

        $this->assertSame('Any message', $record['message']);
        $this->assertSame('app', $record['channel']);
        $this->assertSame(['existing' => 'kept'], $record['extra']);
        $this->assertSame(
            ['request_uri' => '/p?a=[redacted]', 'route' => 'p', 'route_parameters' => [], 'other' => 'kept'],
            $record['context']
        );
    }

    private function processMatchedRoute(string $requestUri, array $routeParameters): array
    {
        return $this->processContext([
            'request_uri' => $requestUri,
            'route' => 'some_route',
            'route_parameters' => $routeParameters,
        ]);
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
