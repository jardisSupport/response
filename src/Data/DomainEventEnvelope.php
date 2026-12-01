<?php

declare(strict_types=1);

namespace JardisSupport\Response\Data;

use DateTimeImmutable;

/**
 * One domain event as it travels through a queue: name, identifier, point in time, tenant and business fields.
 *
 * The wire form is a flat array with exactly the five keys below, in this order:
 * `{event, eventId, occurredAt, tenant, data}`. `occurredAt` is an ATOM text on the wire (`2026-01-15T10:30:00+00:00`,
 * seconds precision), `tenant` is a text or `null` (the request ran without a tenant), `data` holds the business fields
 * of the event and never repeats the other four. `PublishDomainEvents` (`Handler\Event`) writes this form,
 * `ReadDomainEventEnvelope` (`Handler\Event`) reads it back into this object. The key names live here, once.
 */
final readonly class DomainEventEnvelope
{
    public const string KEY_EVENT = 'event';
    public const string KEY_EVENT_ID = 'eventId';
    public const string KEY_OCCURRED_AT = 'occurredAt';
    public const string KEY_TENANT = 'tenant';
    public const string KEY_DATA = 'data';

    /**
     * @param array<string, mixed> $data the business fields of the event
     */
    public function __construct(
        private string $eventName,
        private string $eventId,
        private DateTimeImmutable $occurredAt,
        private ?string $tenant,
        private array $data,
    ) {
    }

    /**
     * The stable business name of the event.
     */
    public function eventName(): string
    {
        return $this->eventName;
    }

    /**
     * The identifier of this one occurrence.
     */
    public function eventId(): string
    {
        return $this->eventId;
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    /**
     * The tenant of the request that produced the event; `null` when it ran without one.
     */
    public function tenant(): ?string
    {
        return $this->tenant;
    }

    /**
     * @return array<string, mixed> the business fields of the event
     */
    public function data(): array
    {
        return $this->data;
    }
}
