<?php

declare(strict_types=1);

namespace BelkaTech\TraceMonitor\StorageClient;

use BelkaTech\TraceMonitor\Entity\OpenSpanEntity;
use BelkaTech\TraceMonitor\Entity\TraceEntity;
use BelkaTech\TraceMonitor\Event\SendUdpPacketEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use BelkaTech\TraceMonitor\Event\UnableToCreateSocketEvent;
use BelkaTech\TraceMonitor\Event\TooLongMessageEvent;
use BelkaTech\TraceMonitor\Event\ExceptionWhileProcessSendInClientEvent;
use BelkaTech\TraceMonitor\Service\MessageSerializer;
use Socket;

class TraceMonitorCollectorClient
{
    private const METHOD_INIT_TRACE = 'init-trace';
    private const METHOD_SET_TRACE_CURRENT_SPAN = 'set-trace-current-span';
    private const METHOD_FREE_PID = 'free-pid';
    private const DATETIME_FORMAT = 'Y-m-d\TH:i:s.uP';

    private string $ip;
    private int $port;
    private int $countParentForDataPackage;
    private int $maxStringLen;
    /** default max in owr systems: 65507 */
    private int $maxMessageLen;
    private EventDispatcherInterface $eventDispatcher;
    /** @var false|Socket $socket */
    private $socket;
    private MessageSerializer $messageSerializer;

    public function __construct(
        string $ip,
        int $port,
        int $countParentForDataPackage,
        int $maxStringLen,
        int $maxMessageLen,
        EventDispatcherInterface $eventDispatcher
    ) {
        $this->ip = $ip;
        $this->port = $port;
        $this->countParentForDataPackage = $countParentForDataPackage;
        $this->maxStringLen = $maxStringLen;
        $this->maxMessageLen = $maxMessageLen;
        $this->eventDispatcher = $eventDispatcher;
        $this->socket = socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
        if ($this->socket === false) {
            $socketError = socket_strerror(socket_last_error());
            $this->eventDispatcher->dispatch(new UnableToCreateSocketEvent($socketError));
        }
        $this->messageSerializer = new MessageSerializer();
    }

    public function initTrace(int $pid, TraceEntity $trace): void
    {
        $dataPackage = [
            'method' => self::METHOD_INIT_TRACE,
            'sentAt' => $this->getNowString(),
            'pid' => (string)$pid,
            'traceId' => $trace->getId(),
            'data' => [
                'context' => $trace->getContext(),
                'tags' => $trace->getTags(),
                'openedAt' => $trace->getOpenedAt()->format(self::DATETIME_FORMAT),
            ],
        ];

        $this->send($dataPackage);
    }

    public function setTraceCurrentSpan(int $pid, string $traceId, ?OpenSpanEntity $currentSpan): void
    {
        if ($currentSpan === null) {
            $data = null;
        } else {
            $data = [
                'span' => $this->spanToArray($currentSpan),
                'parentSpans' => $this->getParentSpansBySpan($currentSpan),
            ];
        }

        $dataPackage = [
            'method' => self::METHOD_SET_TRACE_CURRENT_SPAN,
            'sentAt' => $this->getNowString(),
            'pid' => (string)$pid,
            'traceId' => $traceId,
            'data' => $data,
        ];

        $this->send($dataPackage);
    }

    private function getParentSpansBySpan(
        OpenSpanEntity $span
    ): array {
        $parentSpans = [];
        $parentSpan = $span->getParentSpan();
        for ($i = 0; $i < $this->countParentForDataPackage; $i++) {
            if ($parentSpan === null) {
                break;
            }
            $parentSpans[] = $this->spanToArray($parentSpan);
            $parentSpan = $parentSpan->getParentSpan();
        }
        return $parentSpans;
    }

    private function spanToArray(OpenSpanEntity $spanEntityEntity): array
    {
        return [
            'id' => $spanEntityEntity->getId(),
            'parent' => ($spanEntityEntity->getParentSpan() !== null ? $spanEntityEntity->getParentSpan()->getId(
            ) : null),
            'openedAt' => $spanEntityEntity->getOpenedAt()->format(self::DATETIME_FORMAT),
            'name' => $spanEntityEntity->getName(),
            'context' => $spanEntityEntity->getContext(),
            'tags' => $spanEntityEntity->getTags(),
            'debugBacktrace' => $spanEntityEntity->getDebugBacktrace(),
        ];
    }

    public function freePid(int $pid, string $traceId): void
    {
        $dataPackage = [
            'method' => self::METHOD_FREE_PID,
            'sentAt' => $this->getNowString(),
            'pid' => (string)$pid,
            'traceId' => $traceId,
            'data' => null,
        ];

        $this->send($dataPackage);
    }

    private function send(array $dataPackage): void
    {
        if ($this->socket === false) {
            return;
        }

        $dataPackage = $this->shrinkDataPackage($dataPackage);
        try {
            $message = $this->messageSerializer->serialize($dataPackage);
        } catch (\Throwable $exception) {
            $this->eventDispatcher->dispatch(new ExceptionWhileProcessSendInClientEvent('', $exception));
            return;
        }

        $len = strlen($message);
        if ($len > $this->maxMessageLen) {
            $this->eventDispatcher->dispatch(new TooLongMessageEvent($len, $this->maxMessageLen, $message));
            return;
        }

        try {
            $result = socket_sendto($this->socket, $message, $len, 0, $this->ip, $this->port);
            if ($result === false) {
                throw new \RuntimeException(socket_strerror(socket_last_error($this->socket)));
            }
            $this->eventDispatcher->dispatch(new SendUdpPacketEvent($dataPackage['method'], $message));
        } catch (\Throwable $exception) {
            $this->eventDispatcher->dispatch(new ExceptionWhileProcessSendInClientEvent($message, $exception));
        }
    }

    private function getNowString(): string
    {
        $sentAt = new \DateTimeImmutable();
        return $sentAt->format(self::DATETIME_FORMAT);
    }

    private function shrinkDataPackage(array $dataPackage): array
    {
        if (is_array($dataPackage['data']) !== true) {
            return $dataPackage;
        }
        array_walk_recursive(
            $dataPackage['data'],
            /** @param mixed $item */
            function (&$item) {
                if (is_string($item) === true && strlen($item) > $this->maxStringLen) {
                    $item = substr($item, 0, $this->maxStringLen) . '...';
                }
            }
        );

        return $dataPackage;
    }

    public function __destruct()
    {
        if ($this->socket === false) {
            return;
        }

        socket_close($this->socket);
    }
}
