<?php

declare(strict_types=1);

namespace BelkaTech\TraceMonitor\Service;

use Psr\Log\LoggerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use BelkaTech\TraceMonitor\Event\SpanStackNotEmptyEvent;
use BelkaTech\TraceMonitor\Event\WrongSequenceOfClosingSpanEvent;
use BelkaTech\TraceMonitor\Event\HandleActionsOnNotStartedTraceEvent;
use BelkaTech\TraceMonitor\Event\StartTraceWhileTraceAlreadyStartEvent;
use BelkaTech\TraceMonitor\Entity\OpenSpanEntity;
use BelkaTech\TraceMonitor\Entity\TraceEntity;
use BelkaTech\TraceMonitor\StorageClient\TraceMonitorCollectorClient;

final class TraceMonitorService
{
    private int $pid;
    private int $debugBacktraceLimit;
    private TraceMonitorCollectorClient $traceMonitorCollectorClient;
    private UuidGenerator $uuidGenerator;
    private EventDispatcherInterface $dispatcher;
    private LoggerInterface $logger;
    private ?OpenSpanEntity $currentSpan = null;
    private ?string $traceId = null;

    public function __construct(
        int $pid,
        int $debugBacktraceLimit,
        TraceMonitorCollectorClient $traceMonitorCollectorClient,
        UuidGenerator $uuidGenerator,
        EventDispatcherInterface $dispatcher,
        LoggerInterface $logger
    ) {
        $this->pid = $pid;
        $this->debugBacktraceLimit = $debugBacktraceLimit;
        $this->traceMonitorCollectorClient = $traceMonitorCollectorClient;
        $this->uuidGenerator = $uuidGenerator;
        $this->dispatcher = $dispatcher;
        $this->logger = $logger;
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, string> $tags
     *
     * @return void
     */
    public function openTrace(array $context = [], array $tags = []): void
    {
        if ($this->traceId !== null) {
            $this->logger->error('Failed to start trace: an active trace already exists.');
            $this->dispatcher->dispatch(new StartTraceWhileTraceAlreadyStartEvent());
            return;
        }

        $trace = new TraceEntity(
            $this->uuidGenerator->generateUuid4(),
            (new \DateTimeImmutable()),
            $context,
            $tags
        );
        $this->traceId = $trace->getId();
        $this->traceMonitorCollectorClient->initTrace($this->pid, $trace);
    }

    /**
     * Closes the active trace.
     */
    public function closeTrace(): void
    {
        if (!$this->checkStartedTrace(['method' => 'closeTrace'])) {
            return;
        }

        if ($this->currentSpan !== null) {
            $this->logger->error('Span stack not empty while close trace');
            $spanStack = $this->getAllOpenedSpans();
            $this->dispatcher->dispatch(new SpanStackNotEmptyEvent(count($spanStack), $spanStack));
        }

        $this->traceMonitorCollectorClient->freePid($this->pid, $this->traceId);
        $this->reset();
    }

    /**
     * @param string $spanName
     * @param array<string, mixed> $context
     * @param array<string, string> $tags
     * @param int $backtraceRewind
     *
     * @return string|null
     */
    public function openSpan(
        string $spanName,
        array $context = [],
        array $tags = [],
        int $backtraceRewind = 2
    ): ?string {
        if (!$this->checkStartedTrace(['method' => 'openSpan'])) {
            return null;
        }

        $newSpan = new OpenSpanEntity(
            $this->uuidGenerator->generateUuid4(),
            new \DateTimeImmutable(),
            $spanName,
            $context,
            $tags,
            $this->currentSpan,
            array_slice(
                debug_backtrace(
                    DEBUG_BACKTRACE_IGNORE_ARGS,
                    $this->debugBacktraceLimit + $backtraceRewind
                ),
                $backtraceRewind
            )
        );
        $this->currentSpan = $newSpan;
        $this->traceMonitorCollectorClient->setTraceCurrentSpan($this->pid, $this->traceId, $this->currentSpan);
        return $newSpan->getId();
    }

    /**
     * Close span by span id.
     */
    public function closeSpan(string $spanToCloseId): void
    {
        if (!$this->checkStartedTrace(['method' => 'closeSpan'])) {
            return;
        }

        if ($this->currentSpan === null) {
            // Открытых спанов вообще нет.
            $this->logger->error('Span #' . $spanToCloseId . ' not found in opened spans');
            return;
        }

        if ($this->currentSpan->getId() === $spanToCloseId) {
            // happy path
            $this->closeCurrentSpan();
            $this->traceMonitorCollectorClient->setTraceCurrentSpan($this->pid, $this->traceId, $this->currentSpan);
            return;
        }

        $spanStack = $this->getAllOpenedSpans();
        if (array_key_exists($spanToCloseId, $spanStack) === false) {
            // Среди открытых спанов нету того который хотят закрыть.
            $this->logger->error('Span #' . $spanToCloseId . ' not found in opened spans');
            return;
        }

        // Тут мы знаем что спан который хотят закрыть есть в стеке, но он не последний.
        $this->logger->warning('Wrong sequence of closing span #' . $spanToCloseId);
        $this->dispatcher->dispatch(new WrongSequenceOfClosingSpanEvent($spanToCloseId, $spanStack));

        // Закрываем все спаны пока не доберемся до целевого.
        while ($this->currentSpan->getId() !== $spanToCloseId) {
            $this->closeCurrentSpan();
        }

        // Теперь можем закрыть требуемый спан.
        $this->closeCurrentSpan();

        $this->traceMonitorCollectorClient->setTraceCurrentSpan($this->pid, $this->traceId, $this->currentSpan);
    }

    private function checkStartedTrace(array $checkContext): bool
    {
        if ($this->traceId !== null) {
            return true;
        }
        $this->logger->error('Tracing not started. First use the `openTrace` method.', $checkContext);
        $this->dispatcher->dispatch(new HandleActionsOnNotStartedTraceEvent());
        return false;
    }

    private function closeCurrentSpan(): void
    {
        if ($this->currentSpan === null) {
            return;
        }
        $parentSpan = $this->currentSpan->getParentSpan();
        $this->currentSpan = $parentSpan;
    }

    private function reset()
    {
        $this->traceId = null;
        $this->currentSpan = null;
    }

    public function getCurrentSpan(): ?OpenSpanEntity
    {
        return $this->currentSpan;
    }

    public function getAllOpenedSpans(): array
    {
        $spanStack = [];
        $span = $this->currentSpan;
        while ($span !== null) {
            $spanStack[$span->getId()] = $span;
            $span = $span->getParentSpan();
        }
        return $spanStack;
    }
}
