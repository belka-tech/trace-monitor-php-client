<?php

declare(strict_types=1);

namespace BelkaTech\TraceMonitor\Event;

final class SendUdpPacketEvent extends AbstractTraceMonitorEvent
{
    private string $method;
    private string $message;

    public function __construct(string $method, string $message)
    {
        $this->method = $method;
        $this->message = $message;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getMessage(): string
    {
        return $this->message;
    }
}
