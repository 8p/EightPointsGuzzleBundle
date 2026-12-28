<?php

namespace EightPoints\Bundle\GuzzleBundle\Tests\Resources;

use EightPoints\Bundle\GuzzleBundle\DataCollector\HttpDataCollector;
use EightPoints\Bundle\GuzzleBundle\Log\Logger;
use EightPoints\Bundle\GuzzleBundle\Log\TransferTimings;
use EightPoints\Bundle\GuzzleBundle\Twig\Extension\DebugExtension;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Symfony\Component\HttpFoundation\Request as HttpRequest;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class ProfilerTemplateTest extends TestCase
{
    public function testTimings(): void
    {
        $html = $this->render(new TransferTimings(['dns' => 0.0123, 'until_failure' => 1.5]));

        $this->assertStringContainsString('Timing', $html);
        $this->assertMatchesRegularExpression('#<th>DNS lookup</th>\s*<td>12\.30 ms</td>#', $html);
        $this->assertMatchesRegularExpression('#<th>Until failure</th>\s*<td>1500\.00 ms</td>#', $html);
        $this->assertStringNotContainsString('TLS handshake', $html);
    }

    public function testNoTimings(): void
    {
        $this->assertStringNotContainsString('Timing', $this->render(null));
    }

    private function render(?TransferTimings $timings): string
    {
        $logger = new Logger();
        $collector = new HttpDataCollector([$logger], 0);
        $logger->log(LogLevel::INFO, 'message', ['request' => new Request('GET', 'http://test.com'), 'requestId' => 'id']);
        $logger->addTransferTimingsByRequestId('id', $timings);
        $collector->collect(new HttpRequest(), new HttpResponse());

        $twig = new Environment(new FilesystemLoader(__DIR__ . '/../../src/Resources/views'), ['strict_variables' => true]);
        $twig->addExtension(new DebugExtension());

        return $twig->render('profiler.html.twig', ['collector' => $collector]);
    }
}
