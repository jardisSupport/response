# Continuation — domain events to a queue (PublishDomainEvents, ReadDomainEventEnvelope)

## Domain events to a queue (from 4.6.0)

After the answer of a use case is final (the unit of work is committed), `PublishDomainEvents` hands the events of the scope `EventScope::Domain` to a queue, one envelope per event. A consumer reads an envelope back with `ReadDomainEventEnvelope`. Both meet only in the wire form; the key names live once, as constants of `Data\DomainEventEnvelope`.

```json
{"event":"orderPlaced","eventId":"0193f2a4-6b1e-7c3d-9a40-1f2e3d4c5b6a","occurredAt":"2026-01-15T10:30:00+00:00","tenant":"tenant-a","data":{"orderNumber":"ORD-1","total":12.5,"lines":[{"sku":"A-1","quantity":2}]}}
```

These are the bytes of `tests/Fixture/envelope/domainEvent.json` (plain `json_encode`, as the messaging adapter serialises an array).

```php
// sender, after commit
(new PublishDomainEvents($logger))($answer, $messaging, 'orders', $tenant);   // $messaging: ?MessagingServiceInterface

// consumer, with the decoded message
try {
    $event = (new ReadDomainEventEnvelope())($message);   // DomainEventEnvelope
} catch (NoDomainEventEnvelopeException $e) {
    // a broken message, never an event
}
```

| Case | Result |
|---|---|
| answer not `isSuccess()` (any 4xx/5xx) | nothing handed over |
| `$messaging === null` | nothing handed over, nothing thrown |
| event of `EventScope::Internal` | stays in the system, never checked |
| event of `EventScope::Domain` without `DomainEventInterface` | `\LogicException` naming its class, before the first envelope leaves |
| `publish()` returns `false` or throws | answer unchanged; `error` log with `topic`, `event`, `eventId` (and `exception`); the remaining events are still handed over |
| empty `payload()` | `"data":[]` on the wire, read back as `[]` |

- The topic is a parameter; the package knows no naming rule for it.
- The tenant is the tenant of the request (`null` without one); it travels in the envelope so that the consumer runs in the same tenant.
- `occurredAt` has seconds precision on the wire (ATOM); the reader accepts exactly that form and keeps the offset.
- The messaging adapter refuses a plain object inside an array message (only `JsonSerializable`, `Stringable`, `DateTimeInterface`): a `payload()` must hold plain values and arrays, otherwise `publish()` throws and the miss is logged.
