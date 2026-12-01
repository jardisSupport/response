<?php

declare(strict_types=1);

namespace JardisSupport\Response\Tests\Support\Event;

use DateTimeImmutable;
use JardisSupport\Contract\Kernel\DomainEventInterface;

/**
 * A domain event as a producer hands it over: name, id, point in time and business fields.
 */
final readonly class FakeDomainEvent implements DomainEventInterface
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        private string $name,
        private string $id,
        private DateTimeImmutable $at,
        private array $payload = []
    ) {
    }

    public function eventName(): string
    {
        return $this->name;
    }

    public function eventId(): string
    {
        return $this->id;
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->at;
    }

    public function payload(): array
    {
        return $this->payload;
    }
}
