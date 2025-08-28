<?php

declare(strict_types=1);

namespace BelkaTech\TraceMonitor\Event;

final class ExceptionWhileProcessSendInClientEvent extends AbstractTraceMonitorEvent
{
    private string $message;
    private \Throwable $exception;

    public function __construct(string $message, \Throwable $exception)
    {
        $this->message = $message;
        $this->exception = $exception;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getException(): \Throwable
    {
        return $this->exception;
    }
}
