<?php

namespace EightPoints\Bundle\GuzzleBundle\Log;

use GuzzleHttp\TransferStats;

/**
 * Splits the transfer time of a request into phases (DNS lookup, TCP connection, ...).
 */
class TransferTimings
{
    public const PHASE_DNS = 'dns';
    public const PHASE_CONNECT = 'connect';
    public const PHASE_TLS = 'tls';
    public const PHASE_SEND = 'send';
    public const PHASE_WAIT = 'wait';
    public const PHASE_DOWNLOAD = 'download';
    public const PHASE_WAIT_AND_DOWNLOAD = 'wait_and_download';
    public const PHASE_UNTIL_FAILURE = 'until_failure';

    /** @var array<string, float> */
    private array $phases;

    /**
     * @param array<string, float> $phases Durations in seconds, indexed by PHASE_* constants
     */
    public function __construct(array $phases)
    {
        $this->phases = $phases;
    }

    /**
     * Returns null when the handler gives no cURL timings (e.g. stream or mock handler).
     */
    public static function fromTransferStats(TransferStats $stats): ?self
    {
        $handlerStats = $stats->getHandlerStats();
        if (!isset($handlerStats['namelookup_time'])) {
            return null;
        }

        // cURL reports the time from the start of the request until the end of each phase
        $phaseEnds = [
            self::PHASE_DNS => (float) $handlerStats['namelookup_time'],
            self::PHASE_CONNECT => (float) ($handlerStats['connect_time'] ?? 0),
            self::PHASE_TLS => (float) ($handlerStats['appconnect_time'] ?? 0),
        ];

        // The response alone doesn't mean success: it can be the reply of a proxy, "100 Continue" or have an incomplete body
        $isSuccessful = $stats->hasResponse() && in_array($stats->getHandlerErrorData(), [null, 0], true);

        // "starttransfer_time" can be the time of "100 Continue" instead of the time of the real response
        $isWaitTimeReliable = !$stats->getRequest()->hasHeader('Expect');

        // On failure the next values are not reliable, e.g. 0 or the total time, depending on the libcurl version
        if ($isSuccessful) {
            // PHP 8.4+ with libcurl 8.10+, otherwise the sending time is a part of the waiting time
            $phaseEnds[self::PHASE_SEND] = ($handlerStats['posttransfer_time_us'] ?? 0) / 1_000_000;

            if ($isWaitTimeReliable) {
                $phaseEnds[self::PHASE_WAIT] = (float) ($handlerStats['starttransfer_time'] ?? 0);
            }
        }

        $totalTime = (float) $stats->getTransferTime();
        $phases = [];
        $previousEnd = 0.0;

        foreach ($phaseEnds as $phase => $end) {
            // the phase was skipped (e.g. reused connection, no TLS) or not completed
            if ($end <= 0) {
                continue;
            }

            $end = min(max($end, $previousEnd), $totalTime);
            $phases[$phase] = $end - $previousEnd;
            $previousEnd = $end;
        }

        $lastPhase = self::PHASE_UNTIL_FAILURE;
        if ($isSuccessful) {
            $lastPhase = $isWaitTimeReliable ? self::PHASE_DOWNLOAD : self::PHASE_WAIT_AND_DOWNLOAD;
        }

        $phases[$lastPhase] = $totalTime - $previousEnd;

        return new self($phases);
    }

    /**
     * @return array<string, float> Durations in seconds, indexed by PHASE_* constants
     */
    public function getPhases(): array
    {
        return $this->phases;
    }
}
