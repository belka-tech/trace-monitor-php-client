<?php

declare(strict_types=1);

namespace BelkaTech\Tests\TraceMonitor\Service;

use BelkaTech\TraceMonitor\Event\HandleActionsOnNotStartedTraceEvent;
use BelkaTech\TraceMonitor\Event\WrongSequenceOfClosingSpanEvent;
use BelkaTech\TraceMonitor\Service\TraceMonitorService;
use BelkaTech\TraceMonitor\StorageClient\TraceMonitorCollectorClient;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use BelkaTech\TraceMonitor\Service\UuidGenerator;
use Psr\Log\NullLogger;

class TraceMonitorServiceTest extends TestCase
{
    public function testSuccessfulCloseSpan(): void
    {
        $dispatcher = $this->getMockBuilder(EventDispatcherInterface::class)->onlyMethods(['dispatch'])->getMock();
        $traceMonitorService = $this->createTraceMonitorService($dispatcher);

        $dispatcher->expects($this->never())->method('dispatch');

        $traceMonitorService->openTrace();
        $firstSpan = $traceMonitorService->openSpan('firstSpan');
        $secondSpan = $traceMonitorService->openSpan('secondSpan');
        $thirdSpanId = $traceMonitorService->openSpan('thirdSpan');

        $spanStack = $traceMonitorService->getAllOpenedSpans();
        $this->assertCount(3, $spanStack);

        $traceMonitorService->closeSpan($thirdSpanId);
        $spanStack = $traceMonitorService->getAllOpenedSpans();
        $this->assertCount(2, $spanStack);
        $currentSpan = $traceMonitorService->getCurrentSpan();
        $this->assertEquals($secondSpan, $currentSpan->getId());

        $traceMonitorService->closeSpan($secondSpan);
        $spanStack = $traceMonitorService->getAllOpenedSpans();
        $this->assertCount(1, $spanStack);
        $currentSpan = $traceMonitorService->getCurrentSpan();
        $this->assertEquals($firstSpan, $currentSpan->getId());

        $traceMonitorService->closeSpan($firstSpan);
        $spanStack = $traceMonitorService->getAllOpenedSpans();
        $this->assertCount(0, $spanStack);
        $currentSpan = $traceMonitorService->getCurrentSpan();
        $this->assertNull($currentSpan);
    }

    public function testWrongSequenceOfClosingSpanEventDispatched(): void
    {
        $dispatcher = $this->getMockBuilder(EventDispatcherInterface::class)->onlyMethods(['dispatch'])->getMock();
        $traceMonitorService = $this->createTraceMonitorService($dispatcher);

        $traceMonitorService->openTrace();
        $firstSpanId = $traceMonitorService->openSpan('firstSpan');
        $secondSpanId = $traceMonitorService->openSpan('secondSpan');
        $thirdSpanId = $traceMonitorService->openSpan('thirdSpan');

        $spanStack = $traceMonitorService->getAllOpenedSpans();
        $this->assertCount(3, $spanStack);

        $dispatcher->expects($this->once())
            ->method('dispatch')
            ->with(
                $this->callback(function (WrongSequenceOfClosingSpanEvent $event) use ($firstSpanId, $spanStack) {
                    $this->assertEquals($firstSpanId, $event->getSpanId());
                    $this->assertEquals($spanStack, $event->getStack());

                    return true;
                })
            );

        $traceMonitorService->closeSpan($firstSpanId);

        $spanStack = $traceMonitorService->getAllOpenedSpans();
        $this->assertCount(0, $spanStack);
        $currentSpan = $traceMonitorService->getCurrentSpan();
        $this->assertNull($currentSpan);
    }

    public function testCorrectClosingSpanWithIncorrectClosingSequence(): void
    {
        $dispatcher = $this->getMockBuilder(EventDispatcherInterface::class)->onlyMethods(['dispatch'])->getMock();
        $traceMonitorService = $this->createTraceMonitorService($dispatcher);

        $traceMonitorService->openTrace();
        $firstSpanId = $traceMonitorService->openSpan('firstSpan');
        $secondSpanId = $traceMonitorService->openSpan('secondSpan');
        $thirdSpanId = $traceMonitorService->openSpan('thirdSpan');
        $fourthSpanId = $traceMonitorService->openSpan('fourthSpan');
        $fifthSpanId = $traceMonitorService->openSpan('fifthSpan');

        $spanStack = $traceMonitorService->getAllOpenedSpans();
        $this->assertCount(5, $spanStack);

        $traceMonitorService->closeSpan($thirdSpanId);

        $spanStack = $traceMonitorService->getAllOpenedSpans();
        $this->assertCount(2, $spanStack);
        $currentSpan = $traceMonitorService->getCurrentSpan();
        $this->assertEquals($secondSpanId, $currentSpan->getId());
    }

    public function testHandleActionsOnNotStartedTraceEventDispatched(): void
    {
        $dispatcher = $this->getMockBuilder(EventDispatcherInterface::class)->onlyMethods(['dispatch'])->getMock();
        $traceMonitorService = $this->createTraceMonitorService($dispatcher);

        $dispatcher->expects($this->once())
            ->method('dispatch')
            ->with($this->isInstanceOf(HandleActionsOnNotStartedTraceEvent::class));

        $traceMonitorService->closeSpan('firstSpan');

        $currentSpan = $traceMonitorService->getCurrentSpan();
        $this->assertNull($currentSpan);
    }

    private function createTraceMonitorService(EventDispatcherInterface $dispatcher): TraceMonitorService
    {
        $traceMonitorCollectorClient = $this->createMock(TraceMonitorCollectorClient::class);

        return new TraceMonitorService(
            1,
            10,
            $traceMonitorCollectorClient,
            (new UuidGenerator()),
            $dispatcher,
            (new NullLogger())
        );
    }
}
