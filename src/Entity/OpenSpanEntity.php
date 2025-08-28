<?php

declare(strict_types=1);

namespace BelkaTech\TraceMonitor\Entity;

/**
 * Спан определяет конкретный блок кода.
 * Содержит бек-трейс и относящуюся к точке в коде информацию.
 * Может содержать дочерние спаны.
 */
final class OpenSpanEntity
{
    private string $id;
    private \DateTimeImmutable $openedAt;
    private string $name;
    /** @param array<string, mixed> $context */
    private array $context;
    /** @param array<string, string> $tags */
    private array $tags;
    private array $debugBacktrace;
    private ?OpenSpanEntity $parentSpan;

    /**
     * @param string $id
     * @param \DateTimeImmutable $openedAt
     * @param string $name
     * @param array<string, mixed> $context
     * @param array<string, string> $tags
     * @param OpenSpanEntity|null $parentSpan
     * @param array $debugBacktrace
     */
    public function __construct(
        string $id,
        \DateTimeImmutable $openedAt,
        string $name,
        array $context,
        array $tags,
        ?OpenSpanEntity $parentSpan,
        array $debugBacktrace
    ) {
        $this->id = $id;
        $this->openedAt = $openedAt;
        $this->parentSpan = $parentSpan;
        $this->name = $name;
        $this->context = $context;
        $this->tags = $tags;
        $this->debugBacktrace = $debugBacktrace;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getOpenedAt(): \DateTimeImmutable
    {
        return $this->openedAt;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return $this->context;
    }

    public function getDebugBacktrace(): array
    {
        return $this->debugBacktrace;
    }

    /**
     * @return array<string, string>
     */
    public function getTags(): array
    {
        return $this->tags;
    }

    public function getParentSpan(): ?OpenSpanEntity
    {
        return $this->parentSpan;
    }

    public function isRoot(): bool
    {
        return $this->parentSpan === null;
    }
}
