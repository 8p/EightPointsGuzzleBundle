<?php

namespace EightPoints\Bundle\GuzzleBundle\Tests\Log;

use EightPoints\Bundle\GuzzleBundle\Log\TransferTimings;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\TransferStats;
use PHPUnit\Framework\TestCase;

class TransferTimingsTest extends TestCase
{
    /**
     * @dataProvider provideStats
     *
     * @param array<string, float|int> $handlerStats
     * @param array<string, float> $expectedPhases
     */
    public function testPhases(bool $hasResponse, float $totalTime, array $handlerStats, array $expectedPhases): void
    {
        $timings = TransferTimings::fromTransferStats($this->createStats($hasResponse, $totalTime, $handlerStats));

        $this->assertNotNull($timings);
        $this->assertSame(array_keys($expectedPhases), array_keys($timings->getPhases()));
        foreach ($expectedPhases as $phase => $duration) {
            $this->assertEqualsWithDelta($duration, $timings->getPhases()[$phase], 0.000001, $phase);
        }
        $this->assertEqualsWithDelta($totalTime, array_sum($timings->getPhases()), 0.000001);
    }

    /**
     * @return iterable<string, array{bool, float, array<string, float|int>, array<string, float>}>
     */
    public static function provideStats(): iterable
    {
        yield 'new https connection' => [
            true,
            1.0,
            self::curlStats(0.1, 0.3, 0.6, 0.61, 0.9),
            ['dns' => 0.1, 'connect' => 0.2, 'tls' => 0.3, 'wait' => 0.3, 'download' => 0.1],
        ];
        yield 'new http connection' => [
            true,
            1.0,
            self::curlStats(0.1, 0.3, 0, 0.31, 0.9),
            ['dns' => 0.1, 'connect' => 0.2, 'wait' => 0.6, 'download' => 0.1],
        ];
        yield 'reused connection' => [
            true,
            1.0,
            self::curlStats(0, 0, 0, 0.01, 0.9),
            ['wait' => 0.9, 'download' => 0.1],
        ];
        yield 'sending time is available' => [
            true,
            1.0,
            self::curlStats(0.1, 0.3, 0, 0.31, 0.9) + ['posttransfer_time_us' => 700000],
            ['dns' => 0.1, 'connect' => 0.2, 'send' => 0.4, 'wait' => 0.2, 'download' => 0.1],
        ];
        yield 'connect timeout, old libcurl' => [
            false,
            1.0,
            self::curlStats(0.1, 0, 0, 0, 0),
            ['dns' => 0.1, 'until_failure' => 0.9],
        ];
        yield 'connect timeout, new libcurl' => [
            false,
            1.0,
            self::curlStats(0.1, 0, 0, 1.0, 1.0) + ['posttransfer_time_us' => 1000000],
            ['dns' => 0.1, 'until_failure' => 0.9],
        ];
        yield 'dns failure' => [
            false,
            1.0,
            self::curlStats(0, 0, 0, 0, 0),
            ['until_failure' => 1.0],
        ];
        yield 'inconsistent values never give negative durations' => [
            true,
            1.0,
            self::curlStats(0.4, 0.3, 0, 0.3, 1.2),
            ['dns' => 0.4, 'connect' => 0.0, 'wait' => 0.6, 'download' => 0.0],
        ];
    }

    public function testFailureWithResponse(): void
    {
        $stats = new TransferStats(new Request('GET', 'http://test.com'), new Response(), 1.0, 28, self::curlStats(0.1, 0.3, 0, 0.31, 0.4));
        $timings = TransferTimings::fromTransferStats($stats);

        $this->assertNotNull($timings);
        $this->assertSame(['dns', 'connect', 'until_failure'], array_keys($timings->getPhases()));
        $this->assertEqualsWithDelta(0.7, $timings->getPhases()['until_failure'], 0.000001);
    }

    public function testWaitingIsNotSeparatedWithExpectHeader(): void
    {
        $request = new Request('POST', 'http://test.com', ['Expect' => '100-Continue']);
        $handlerStats = self::curlStats(0.1, 0.3, 0, 0.31, 0.32) + ['posttransfer_time_us' => 500000];
        $timings = TransferTimings::fromTransferStats(new TransferStats($request, new Response(), 1.0, 0, $handlerStats));

        $this->assertNotNull($timings);
        $this->assertSame(['dns', 'connect', 'send', 'wait_and_download'], array_keys($timings->getPhases()));
        $this->assertEqualsWithDelta(0.5, $timings->getPhases()['wait_and_download'], 0.000001);
    }

    public function testNoTimingsWithoutCurlStats(): void
    {
        $this->assertNull(TransferTimings::fromTransferStats($this->createStats(true, 1.0, [])));
    }

    /**
     * @param array<string, float|int> $handlerStats
     */
    private function createStats(bool $hasResponse, float $totalTime, array $handlerStats): TransferStats
    {
        return new TransferStats(new Request('GET', 'http://test.com'), $hasResponse ? new Response() : null, $totalTime, null, $handlerStats);
    }

    /**
     * @return array<string, float>
     */
    private static function curlStats(float $dns, float $connect, float $tls, float $preTransfer, float $startTransfer): array
    {
        return [
            'namelookup_time' => $dns,
            'connect_time' => $connect,
            'appconnect_time' => $tls,
            'pretransfer_time' => $preTransfer,
            'starttransfer_time' => $startTransfer,
        ];
    }
}
