<?php

declare(strict_types=1);

namespace BelkaTech\TraceMonitor;

use BelkaTech\TraceMonitor\Service\TraceMonitorService;

final class TraceMonitor
{
    private static ?TraceMonitorService $traceMonitorService = null;

    /**
     * @param TraceMonitorService $traceMonitorService
     * @param array<string, mixed> $context
     * @param array<string, string> $tags
     *
     * @return void
     */
    public static function openTrace(
        TraceMonitorService $traceMonitorService,
        array $context = [],
        array $tags = []
    ): void {
        self::$traceMonitorService = $traceMonitorService;
        self::$traceMonitorService->openTrace($context, $tags);
    }

    public static function closeTrace(): void
    {
        if (self::$traceMonitorService === null) {
            return;
        }
        self::$traceMonitorService->closeTrace();
    }

    /**
     * @param string $spanName
     * @param array<string, mixed> $context
     * @param array<string, string> $tags
     * @param int $backtraceRewind
     *
     * @return string|null
     */
    public static function openSpan(
        string $spanName,
        array $context = [],
        array $tags = [],
        int $backtraceRewind = 2
    ): ?string {
        if (self::$traceMonitorService === null) {
            return null;
        }
        return self::$traceMonitorService->openSpan($spanName, $context, $tags, $backtraceRewind);
    }

    public static function closeSpan(string $spanId): void
    {
        if (self::$traceMonitorService === null) {
            return;
        }
        self::$traceMonitorService->closeSpan($spanId);
    }

    /**
     * @param string $spanName
     * @param callable $callback
     * @param array<string, mixed> $context
     * @param array<string, string> $tags
     * @param int $traceRewind
     *
     * @return mixed
     */
    public static function openSpanCallback(
        string $spanName,
        callable $callback,
        array $context = [],
        array $tags = [],
        int $traceRewind = 3
    ) {
        $spanId = self::openSpan($spanName, $context, $tags, $traceRewind);
        try {
            return $callback();
        } finally {
            if ($spanId !== null) {
                self::closeSpan($spanId);
            }
        }
    }
}
