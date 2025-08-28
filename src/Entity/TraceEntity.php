<?php

declare(strict_types=1);

namespace BelkaTech\TraceMonitor\Entity;

/**
 * Объект содержит рефференсную информацию об окружении.
 * Открывается один на все спаны
 */
final class TraceEntity
{
    private string $id;
    private \DateTimeImmutable $openedAt;
    /** @param array<string, mixed> $context */
    private array $context;
    /** @param array<string, string> $tags */
    private array $tags;

    /**
     * @param string $id
     * @param \DateTimeImmutable $openedAt
     * @param array<string, mixed> $context
     * @param array<string, string> $tags
     */
    public function __construct(
        string $id,
        \DateTimeImmutable $openedAt,
        array $context,
        array $tags
    ) {
        $this->id = $id;
        $this->openedAt = $openedAt;
        $this->context = $context;
        $this->tags = $tags;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getOpenedAt(): \DateTimeImmutable
    {
        return $this->openedAt;
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return $this->context;
    }

    /**
     * @return array<string, string>
     */
    public function getTags(): array
    {
        return $this->tags;
    }
}
