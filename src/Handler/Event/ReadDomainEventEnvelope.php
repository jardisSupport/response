<?php

declare(strict_types=1);

namespace JardisSupport\Response\Handler\Event;

use DateTimeImmutable;
use DateTimeInterface;
use JardisSupport\Response\Data\DomainEventEnvelope;
use JardisSupport\Response\Exception\NoDomainEventEnvelopeException;

/**
 * Reads the envelope of a domain event - the array a consumer got from the queue - back into a
 * {@see DomainEventEnvelope}: the counterpart of {@see PublishDomainEvents}.
 *
 * - `event` and `eventId` are non-empty texts.
 * - `occurredAt` is an ATOM text (`2026-01-15T10:30:00+00:00`) and comes back as `DateTimeImmutable` with its offset.
 * - `tenant` is present and is a text or `null`.
 * - `data` is an array (an empty JSON object decoded as array is `[]`).
 * - Anything else - a key missing, a value of another type, a time in another format - is not the envelope of a domain
 *   event: {@see NoDomainEventEnvelopeException}. A sixth key is not read.
 *
 * Atomic closure - one entry point.
 */
final class ReadDomainEventEnvelope
{
    /**
     * @param array<mixed> $envelope the decoded message
     * @throws NoDomainEventEnvelopeException when the array is not the envelope of a domain event
     */
    public function __invoke(array $envelope): DomainEventEnvelope
    {
        $data = $this->field($envelope, DomainEventEnvelope::KEY_DATA);
        if (!is_array($data)) {
            throw $this->broken(DomainEventEnvelope::KEY_DATA, 'is not an object');
        }
        $tenant = $this->field($envelope, DomainEventEnvelope::KEY_TENANT);
        if ($tenant !== null && !is_string($tenant)) {
            throw $this->broken(DomainEventEnvelope::KEY_TENANT, 'is neither a text nor null');
        }

        /** @var array<string, mixed> $data the business fields; keys of a decoded JSON object are texts */
        return new DomainEventEnvelope(
            $this->text($envelope, DomainEventEnvelope::KEY_EVENT),
            $this->text($envelope, DomainEventEnvelope::KEY_EVENT_ID),
            $this->occurredAt($this->text($envelope, DomainEventEnvelope::KEY_OCCURRED_AT)),
            $tenant,
            $data
        );
    }

    /**
     * @param array<mixed> $envelope
     */
    private function field(array $envelope, string $key): mixed
    {
        if (!array_key_exists($key, $envelope)) {
            throw $this->broken($key, 'is missing');
        }

        return $envelope[$key];
    }

    /**
     * @param array<mixed> $envelope
     */
    private function text(array $envelope, string $key): string
    {
        $value = $this->field($envelope, $key);
        if (!is_string($value) || $value === '') {
            throw $this->broken($key, 'is not a non-empty text');
        }

        return $value;
    }

    private function occurredAt(string $text): DateTimeImmutable
    {
        $instant = DateTimeImmutable::createFromFormat('!' . DateTimeInterface::ATOM, $text);
        if ($instant === false || $instant->format(DateTimeInterface::ATOM) !== $text) {
            throw $this->broken(DomainEventEnvelope::KEY_OCCURRED_AT, 'is not an ATOM time');
        }

        return $instant;
    }

    private function broken(string $key, string $fault): NoDomainEventEnvelopeException
    {
        return new NoDomainEventEnvelopeException(
            sprintf('The key "%s" of the domain event envelope %s.', $key, $fault)
        );
    }
}
