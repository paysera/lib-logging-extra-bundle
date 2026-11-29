<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\Tests\Functional;

use Gelf\Message;
use Paysera\LoggingExtraBundle\Tests\Functional\Fixtures\Handler\TestGraylogHandler;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

class FunctionalMatchedRouteRecordTest extends FunctionalTestCase
{
    public function testMatchedRouteRecordKeepsNamesOnly(): void
    {
        $message = $this->fetchMatchedRouteMessage($this->setUpContainer('basic.yml'));

        $this->assertNamesOnly($message);
    }

    /**
     * @dataProvider provideApplicationProcessorCases
     */
    public function testMatchedRouteRecordIsRedactedBeforeApplicationProcessors(string $testCase): void
    {
        $message = $this->fetchMatchedRouteMessage($this->setUpContainer($testCase));

        $this->assertNamesOnly($message);
        $this->assertStringContainsString('***', json_encode($message->toArray()));
    }

    public function provideApplicationProcessorCases(): array
    {
        return [
            'processor for every channel' => ['route_parameters_masked.yml'],
            'processor for the request channel' => ['route_parameters_masked_channel.yml'],
        ];
    }

    private function fetchMatchedRouteMessage(ContainerInterface $container): Message
    {
        $this->handleRequest(Request::create('/avatar/routeuser12345.jpg?sample1234'));

        /** @var TestGraylogHandler $graylogHandler */
        $graylogHandler = $container->get('graylog_handler');
        $messages = array_values(array_filter(
            $graylogHandler->flushPublishedMessages(),
            static function (Message $message): bool {
                return strpos($message->getShortMessage(), 'Matched route') === 0;
            }
        ));
        $this->assertCount(1, $messages);

        return $messages[0];
    }

    private function assertNamesOnly(Message $message): void
    {
        $this->assertSame('http://localhost/avatar/{userId}.jpg?[redacted]', $message->getAdditional('ctxt_request_uri'));
        $this->assertStringNotContainsString('routeuser12345', json_encode($message->toArray()));
        $this->assertStringNotContainsString('sample1234', json_encode($message->toArray()));
    }
}
