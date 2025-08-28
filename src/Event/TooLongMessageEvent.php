<?php

declare(strict_types=1);

namespace BelkaTech\TraceMonitor\Event;

final class TooLongMessageEvent extends AbstractTraceMonitorEvent
{
    private int $len;
    private int $maxLen;
    private string $message;

    public function __construct(int $len, int $maxLen, string $message)
    {
        $this->len = $len;
        $this->maxLen = $maxLen;
        $this->message = $message;
    }

    public function getLen(): int
    {
        return $this->len;
    }

    public function getMaxLen(): int
    {
        return $this->maxLen;
    }

    public function getMessage(): string
    {
        return $this->message;
    }
}
