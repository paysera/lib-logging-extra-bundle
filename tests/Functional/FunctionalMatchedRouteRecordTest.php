<?php

declare(strict_types=1);

namespace Paysera\LoggingExtraBundle\Tests\Functional;

use Gelf\Message;
use Paysera\LoggingExtraBundle\Tests\Functional\Fixtures\Handler\TestGraylogHandler;
use Symfony\Component\HttpFoundation\Request;

class FunctionalMatchedRouteRecordTest extends FunctionalTestCase
{
    public function testMatchedRouteRecordKeepsNamesOnly(): void
    {
        $container = $this->setUpContainer('basic.yml');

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
        $requestUri = $messages[0]->getAdditional('ctxt_request_uri');
        $this->assertSame('http://localhost/avatar/{userId}.jpg?[redacted]', $requestUri);
        $this->assertStringNotContainsString('routeuser12345', json_encode($messages[0]->toArray()));
        $this->assertStringNotContainsString('sample1234', json_encode($messages[0]->toArray()));
    }
}
