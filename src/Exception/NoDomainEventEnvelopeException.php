<?php

declare(strict_types=1);

namespace JardisSupport\Response\Exception;

/**
 * Raised when a message from a queue is not the envelope of a domain event
 * (a key of `{event, eventId, occurredAt, tenant, data}` missing or of the wrong type,
 * `occurredAt` no ATOM text).
 *
 * The reader of the envelope ({@see \JardisSupport\Response\Handler\Event\ReadDomainEventEnvelope}) throws it;
 * the consumer treats it as a broken message, never as an event.
 */
final class NoDomainEventEnvelopeException extends \RuntimeException
{
}
