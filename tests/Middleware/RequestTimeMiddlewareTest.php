<?php

namespace EightPoints\Bundle\GuzzleBundle\Tests\Middleware;

use EightPoints\Bundle\GuzzleBundle\DataCollector\HttpDataCollector;
use EightPoints\Bundle\GuzzleBundle\Log\Logger;
use EightPoints\Bundle\GuzzleBundle\Log\LoggerInterface;
use EightPoints\Bundle\GuzzleBundle\Middleware\RequestTimeMiddleware;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\TransferStats;
use PHPUnit\Framework\MockObject\MockBuilder;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class RequestTimeMiddlewareTest extends TestCase
{
    /** @var LoggerInterface|MockObject */
    protected $logger;

    public function setUp(): void
    {
        $this->logger = $this->getMockBuilder(Logger::class)->getMock();
    }

    public function testInvoke(): void
    {
        $httpDataCollector = new HttpDataCollector([$this->logger], 0);

        $request = new Request('GET', 'http://test.com');
        $handler = new MockHandler([new Response(200)]);

        $requestTimeMiddleware = new RequestTimeMiddleware($this->logger, $httpDataCollector);
        $invokeResult = $requestTimeMiddleware($handler);
        $invokeResult($request, ['request_id' => uniqid()]);

        $lastOptions = $handler->getLastOptions();
        $this->assertArrayHasKey('on_stats', $lastOptions);
        $this->assertNotNull($lastOptions['request_id']);
        $this->assertInstanceOf(\Closure::class, $lastOptions['on_stats']);

        $transferStats = new TransferStats($request, null, 3.14);
        call_user_func($lastOptions['on_stats'], $transferStats);

        $this->assertEquals(3.14, $httpDataCollector->getTotalTime());
    }

    public function testInvokeWithInitialOnStats(): void
    {
        $httpDataCollector = new HttpDataCollector([$this->logger], 0);

        $request = new Request('GET', 'http://test.com');
        $handler = new MockHandler([new Response(200)]);

        $onStatsCallable = $this->createCallableMock();
        $onStatsCallable->expects(self::once())
            ->method('__invoke');

        $requestTimeMiddleware = new RequestTimeMiddleware($this->logger, $httpDataCollector);
        $invokeResult = $requestTimeMiddleware($handler);
        $invokeResult($request, ['on_stats' => $onStatsCallable]);

        $lastOptions = $handler->getLastOptions();
        $this->assertArrayHasKey('on_stats', $lastOptions);
        $this->assertInstanceOf(\Closure::class, $lastOptions['on_stats']);

        $transferStats = new TransferStats($request, null, 3.14);
        call_user_func($lastOptions['on_stats'], $transferStats);

        $this->assertEquals(3.14, $httpDataCollector->getTotalTime());
    }

    public function testTimingsAreAddedToLogMessage(): void
    {
        $logger = new Logger();
        $httpDataCollector = new HttpDataCollector([$logger], 0);
        $logger->info('', ['requestId' => 'id']);

        $request = new Request('GET', 'http://test.com');
        $handler = new MockHandler([new Response(200)]);
        (new RequestTimeMiddleware($logger, $httpDataCollector))($handler)($request, ['request_id' => 'id']);

        $transferStats = new TransferStats($request, new Response(200), 3.0, 0, ['namelookup_time' => 1.0, 'starttransfer_time' => 2.0]);
        call_user_func($handler->getLastOptions()['on_stats'], $transferStats);

        $message = $logger->getMessages()['id'];
        $this->assertSame(3.0, $message->getTransferTime());
        $this->assertNotNull($message->getTransferTimings());
        $this->assertSame(['dns' => 1.0, 'wait' => 1.0, 'download' => 1.0], $message->getTransferTimings()->getPhases());
    }

    /**
     * @return callable|MockObject
     */
    private function createCallableMock()
    {
        if (method_exists(MockBuilder::class, 'addMethods')) {
            return $this
                ->getMockBuilder(\stdClass::class)
                ->addMethods(['__invoke'])
                ->getMock();
        }

        return $this->createPartialMock(\stdClass::class, ['__invoke']);
    }
}
