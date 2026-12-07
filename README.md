# jardissupport/response

Response building for Jardis request-response use cases: what a finished use case answers, in one shape. The package holds the response objects, the failure forms, the `data` of the response envelope `{status, data, errors, meta}`, the read answers and the door steps in front of a use case (input check, mapping of thrown failures, logging of the 5xx cause), and hands the domain events of a successful answer to a queue. It does not run a process and has no dependency on the process engine.

## Groups (`src/`)

| Group | Content |
|---|---|
| Response objects | `Data/Response/ContextResponse`, `Data/Response/DomainResponse`, `Handler/Response/TransformResponse` (context response to `DomainResponseInterface`, injected PSR-20 clock) |
| Failure forms | `Data/Failure/{FailureForm, ValidationFailure, Forbidden, NotFound, Conflict, RuleViolation}`, `Handler/Failure/{BuildFailureForm, BuildFailureOutcome, ValidationPayload, ForbiddenPayload, NotFoundPayload, ConcurrencyConflictPayload, RuleViolationPayload, DescribeFieldFinding}` |
| Envelope data | `Handler/Response/BuildResponseData` (the `data` of the envelope from status, response, declared message key and process name; no wire projection) |
| Door steps | `Handler/Door/{ValidateInput, RequireResource}`, `Handler/Failure/{MapThrowable, LogCause, LogFailure}`; results `Data/InputFindings`, `Data/MappedFailure` |
| Answer closures | `Handler/Answer/{AnswerFindings, AnswerForbidden, AnswerNotFound, AnswerRuleViolation, AnswerOutcome, AnswerThrowable, AnswerCommand, AnswerRead}`, `Handler/Response/{ProjectAnswer, ProjectRows, ReshapeAnswer, ProjectAnswerRows, ProjectOutcome}` (see below): each turns one situation of a door into the finished `DomainResponseInterface` (data into the context response, then the transformer) |
| Request mapper | `Handler/Request/{ReadRequired, ReadBodyNullable, ReadTransportOptional, ReadTransportList, FindUnknownKeys, RebaseFindings, BuildRequestFindings}`, `Handler/Request/Accept/{Body*, Transport*}` (15 accept closures), `Handler/Answer/AnswerInvalidRequest` (see below): reads the fields of a request that is already decoded to arrays, collects every fault and answers 400 |
| Read the answer of another domain | `Handler/Response/DecodeAnswer` (body text and status code to `DomainResponseInterface`; see below), `Handler/Response/RequireLosslessBody` (refuses what the decoder would lose: integer beyond 64 bits, underflow to zero, key twice; fails closed), `Exception/NoJardisAnswerException` (not the answer of a Jardis domain) |
| Domain events to a queue | `Handler/Event/PublishDomainEvents` (hands the domain events of a successful answer to a queue, one envelope each; see below), `Handler/Event/ReadDomainEventEnvelope` (the counterpart for the consumer), `Data/DomainEventEnvelope` (the read envelope; the five key names), `Exception/NoDomainEventEnvelopeException` (not the envelope of a domain event) |
| Read and write answers | `Data/ReadResult` (list with total, a list with a capped total (`ofCappedList`, `isCapped()`), the lazy forms `ofCountedList` and `ofCappedCountedList` that take a `Closure(): int` and count only when the total is read, or one optional item), `Data/LazyCount` (the count cell behind the lazy forms), `Data/Reference` (root identifier under its wire name plus child references) |
| Outcome form | `Data/Response/OutcomeForm` (readonly `fields` in wire order, `rowCuts` field => row keys; names only, no wire types), used by `ProjectOutcome` (see below) |
| Rule outcome | `Data/RuleResult` (`pass()` or `reject(rule, messageKey, context)`; answered as 422 by `AnswerRuleViolation`) |
| Configuration error | `Exception/ConfigurationException` (unusable runtime wiring) |

74 classes, every handler `final` with exactly one public entry point (`__invoke`).

## Door steps in order

The door of a use case (the generated handler) composes the steps. The package ships the steps, not the composition.

| # | Step | Does | Answer |
|---|---|---|---|
| 1 | `ValidateInput` | checks the input with the injected `ValidatorInterface` | `InputFindings`; valid exactly when `fields === []`, else the door answers 400 |
| 2 | transaction bracket | not in this package - `jardissupport/repository` | - |
| 3 | `MapThrowable`, `LogCause` | maps a thrown failure to status and response; logs a 5xx cause (skips a cause marked as already reported) | `MappedFailure {status, response}`; `LogCause` returns nothing |
| 4 | `BuildResponseData`, `TransformResponse` | the `data` of the envelope, then the `DomainResponse` | `{status, data, errors, meta}` |

`MapThrowable` knows the owner: `$owner = true` (no transaction was open on entry) answers a stale write with 409, the two contract markers (`ConcurrencyConflictExceptionInterface` with 409, `ValidationExceptionInterface` with 400) with their own fields and everything else with 500 - an access denial is no case of its own any more: the delivery layer (`jardiscore/app`, `RequireRight`) answers 403 before the domain runs, so a thrown denial is an unknown failure. `$owner = false` (a nested run) throws only the `TransientConflictException` and 5xx causes on, so the owner repeats the work and logs the cause once. Every 4xx is always mapped, never thrown.

## Answer closures

A door answers by calls only: no loop, no status comparison, no data assembly. Every closure takes the result of the run (`$this->result()`) and the transformer (`$this->transformer()`, it carries the clock and the class version) and returns the finished `DomainResponseInterface`.

| Closure | Situation | Status |
|---|---|---|
| `AnswerFindings($result, $transform, InputFindings)` | the input check found failing fields | 400 |
| `AnswerForbidden($result, $transform, array $context)` | the caller may not do this; the context names what was refused (payload in `data`, `errors` empty) | 403 |
| `AnswerNotFound($result, $transform, array $context)` | the addressed aggregate does not exist | 404 |
| `AnswerRuleViolation($result, $transform, RuleResult)` | a business rule rejected the request | 422 |
| `AnswerOutcome($result, $transform, AnswerableOutcomeInterface, string $processName)` | a process run ended: its Domain events and errors, then the response (200) or the failure form of the reject (4xx) | outcome status |
| `AnswerThrowable($result, $transform, Throwable, bool $owner, string $aggregate)` | a thrown failure: maps it (`MapThrowable`), logs nothing | 400 / 409 / 500, or thrown on |
| `AnswerCommand($result, $transform, Reference, string $aggregate)` | a finished write: the reference, never the objects | 200 |
| `AnswerRead($result, $transform, ReadResult, string $type)` | a single read: `@type` plus the item's public fields, empty data when nothing was found | 200 |

`LogFailure($cause, $process, $owner, $answer)` is the logging step, deliberately not part of any answer closure: it writes the cause (`LogCause`) only when the caller owns the run (`owner`, no transaction was open on entry) and the answer is a 5xx. A nested run throws the cause on (`AnswerThrowable` does), its owner logs it once.

Every closure is creatable without constructor arguments (`$this->handle(AnswerFindings::class)`); the collaborators are constructor defaults. `LogFailure` takes the logger by name: `$this->handle(LogFailure::class, logger: $this->resource()->logger())`. `AnswerOutcome` reads the outcome through `JardisSupport\Contract\Kernel\AnswerableOutcomeInterface` (contracts), so the package still knows no process engine.

`Reference` carries the wire name of the business identifier (`new Reference('ORD-1', [], 'orderNumber')` answers `{"@type": "order", "orderNumber": "ORD-1"}`); child references are answered under their keys - one child as its identifier (or `null`), a child list as a list. Without a name the root answers as `id`.

`ProjectAnswer($response, string ...$fields)` is the outer-door closure: it cuts a finished answer down to its outer contract. Inside, an answer may carry more than the outside promises (`{@type, id, orderNumber}` inside, `{@type, orderNumber}` outside). A 2xx answer keeps `@type` plus exactly the named fields that exist in its data (order as in the data; a missing field is not added, an unknown name is no error); status, errors, metadata and the events of every scope are carried over unchanged. A non-2xx answer comes back as the same instance. The closure knows no field name of its own - only the list it is given.

```php
$outer = ($this->handle(ProjectAnswer::class))($inner, 'orderNumber');   // {@type, orderNumber}, status and events as inside
```

`ProjectRows($rows, string ...$fields)` is the same cut for the rows of a list: each row of the result holds exactly the named keys, in the order of the names; nothing is added and a `null` value stays `null`. It differs from `ProjectAnswer` on purpose - there an unknown name is no error, here a named key a row does not carry is drift between the declared contract and the data and fails loudly: `\UnexpectedValueException` with the row index and the field (the door answers it through `MapThrowable` as 500). The same exception answers `$rows` that are no list and a row that is neither an array nor an object; a cut without any field is a wiring error (`\InvalidArgumentException`). A row may be an object (a typed read projection): its public properties are the keys of the row, a property that is not public or not initialised counts as missing, and the result is a list of arrays either way. Like `ProjectAnswer` it knows no field name of its own.

```php
$rows = ($this->handle(ProjectRows::class))($found->items(), 'orderNumber', 'status');   // [{orderNumber, status}, ...]
```

`ReshapeAnswer($response, \Closure $step)` reshapes the `data` of a 2xx answer: the step receives the data and returns the new data; status, errors, metadata and the events of every scope are carried over. A non-2xx answer comes back as the same instance and the step is not called. `ProjectAnswer` is built on it (one rebuild for both). The closure knows no field name - what the data becomes is the step's business.

`ProjectAnswerRows($response, array $cuts)` cuts the rows of lists inside a 2xx answer: `$cuts` maps a field of the data to the row keys that list keeps, each field is cut with `ProjectRows` (a row lacking a named key fails loudly with `\UnexpectedValueException`; rows may be arrays or objects with public properties, the cut field holds arrays). A field that is not in the data or is `null` is skipped without error; other fields pass unchanged; non-2xx is the same instance.

```php
$outer = ($this->handle(ProjectAnswerRows::class))($inner, ['orders' => ['orderNumber', 'status']]);
```

`ProjectOutcome($response, array $forms)` cuts the 2xx answer of a process to the outcome that ran: the data carries the marker `@outcome` (`ProjectOutcome::KEY`, the same literal as `MarkOutcome::KEY` of `workflow`), `$forms` maps each outcome name to an `OutcomeForm(fields, rowCuts)`. The answer keeps `@type`, `@outcome` and exactly the fields of that form in the form's order (a field of another form is gone, a missing field is not added) and the rows are cut by the form's `rowCuts`. Built on `ReshapeAnswer` and `ProjectAnswerRows`; non-2xx is the same instance; a 2xx answer without `@outcome` or with an unknown outcome raises `ConfigurationException`. The form carries names only - the projection of values to the wire stays the caller's step (`ProjectWire` of the data package).

```php
$outer = ($this->handle(ProjectOutcome::class))($inner, [
    'released' => new OutcomeForm(['orderNumbers', 'invoiceNumber']),
    'deferred' => new OutcomeForm(['reason']),
]);
```

`RequireResource($resource, string $name)` is a door step: a resource the kernel does not provide (`null`) raises `ConfigurationException` (`Required resource "<name>" is not provided by the kernel`, the door answers it through `MapThrowable` as 500); otherwise the very same object comes back.

## Reading the answer of another domain

`DecodeAnswer` is the way back from the wire: `(new DecodeAnswer())($body, $status)` takes the body text and the status code a client returned (no PSR-7 type, the package knows no HTTP) and answers the `DomainResponseInterface` the other domain built. A 204 without a body is an empty answer with status 204. Every other answer needs a JSON object with `status`, `data`, `errors`, `meta` (the last three objects) whose `status` equals the given one. `data` and `meta` come back as arrays (nested objects too, only an empty object stays an object so that it is written as `{}` again), `errors` in the contract type (a list of texts per key; a text becomes a list with one entry, any other value its JSON text), and the response carries no events. Written back with the encoder of the envelope, the bytes are identical for every case of the wire contract; 401 and 403 are the exception because the delivery layer (`jardiscore/app`) writes `errors` there as texts and objects.

What is not the answer of a Jardis domain - not JSON, a key of the envelope missing, the HTTP status differs from the `status` of the envelope, a status outside `ResponseStatus` (a gateway 502, a redirect 302), a 204 with a body, a number without a JSON form (`1e999`, `-1e999`) at any depth of `data`, `meta` or `errors`, an integer beyond 64 bits (`99999999999999999999`, `-9223372036854775809`: the decoder would read a float, another value and type; `PHP_INT_MAX`, `PHP_INT_MIN` and every number written with a fraction or exponent stay as they are) or a number with a non-zero mantissa that underflows to zero (`1e-400`: read as `0.0`; the border is the zero - `0`, `0.0`, `-0.0`, `1e-300`, `5e-324` and numbers rounded in their last digits such as `0.1000000000000000055511151231257827` stay answers) or a key twice in one object (`{"a":1,"a":2}`: the decoder would keep only the last value; `"a"` and `"A"` are two keys, a key twice in different objects is fine) anywhere in the body, found by `RequireLosslessBody` on the token stream (a linear `strspn`/`strcspn` walk without a regular expression, so no size of the body ends it half way, and a scan that cannot reach the end of the body refuses it) so that text inside a string value is never looked at, a key of `errors` that is a number, an object at any depth of `data` or `meta` with the keys `0`, `1`, ... of a list (a real list, `[]` and `{}` stay what they were), a key with a leading NUL byte at any depth - raises `NoJardisAnswerException` (`final`, extends `\RuntimeException`); the caller treats it as a failure of the transport. Domain code may import `DecodeAnswer` and `NoJardisAnswerException`.

```php
$answer = (new DecodeAnswer())((string) $httpResponse->getBody(), $httpResponse->getStatusCode());   // DomainResponseInterface
```

## Domain events to a queue

A successful answer may carry events of the scope `EventScope::Domain` - events announced outside the system. `PublishDomainEvents` hands them to a queue after the answer is final, one envelope per event; `ReadDomainEventEnvelope` reads an envelope back on the consumer side. Both meet only in the wire form, a flat array with five keys:

```json
{"event":"orderPlaced","eventId":"0193f2a4-6b1e-7c3d-9a40-1f2e3d4c5b6a","occurredAt":"2026-01-15T10:30:00+00:00","tenant":"tenant-a","data":{"orderNumber":"ORD-1","total":12.5}}
```

| Key | Value |
|---|---|
| `event` | `DomainEventInterface::eventName()` |
| `eventId` | `DomainEventInterface::eventId()` |
| `occurredAt` | `DomainEventInterface::occurredAt()` as ATOM text (seconds, with offset) |
| `tenant` | the tenant of the request, or `null` |
| `data` | `DomainEventInterface::payload()` - the business fields only; an empty payload is `[]` on the wire |

```php
// after the answer is final (the unit of work is committed)
(new PublishDomainEvents($logger))($answer, $messaging, 'orders', $tenant);   // void

// in the consumer, with the decoded message
$event = (new ReadDomainEventEnvelope())($message);   // DomainEventEnvelope
$event->eventName(); $event->data(); $event->tenant(); $event->eventId(); $event->occurredAt();
```

- Only a successful answer (`isSuccess()`) and only `EventScope::Domain`; internal events and every failed answer hand over nothing.
- `$messaging` is a `MessagingServiceInterface` or `null`; with `null` nothing happens and nothing is thrown. The topic is the caller's choice, the package has no naming rule for it.
- Every event of the domain scope must implement `DomainEventInterface` (`contracts`). Another object is a programming error: `\LogicException` with its class name, raised before the first envelope leaves.
- The answer is already committed when the step runs, so a queue that answers `false` or throws does not turn it into a failure: the miss goes to the optional PSR-3 logger (`error`, context `topic`, `event`, `eventId`, `exception` when thrown), the remaining events are still handed over, nothing is thrown on.
- `ReadDomainEventEnvelope` takes the decoded array: `event` and `eventId` non-empty texts, `occurredAt` an ATOM text (back as `DateTimeImmutable` with its offset), `tenant` present as text or `null`, `data` an array. Anything else raises `NoDomainEventEnvelopeException` (`final`, extends `\RuntimeException`); a sixth key is not read.

The bytes of one envelope are fixed in `tests/Fixture/envelope/domainEvent.json`.

## Request mapper

The input check of a transport that cannot rely on a typed DTO: the door reads the path/query values and the decoded JSON body as plain arrays, one closure per field, and answers every fault of the request at once. No PSR-7, no router - the closures take arrays, so a Symfony controller, a CLI command or a queue worker uses them as well as an HTTP delivery layer. (Decoding the body, building the server request and resolving the class version are transport work and stay in `jardiscore/app`.)

| Closure | Does |
|---|---|
| `ReadRequired($source, $name, $accept, $fallback, &$fields)` | a REQUIRED value: absent is a `missing` finding, a value the accept closure refuses a `type` finding; the fallback stands in |
| `ReadTransportOptional($source, $name, $accept, &$fields)` | an OPTIONAL path/query value: absent, `''` or `null` is "not given" (`null`) |
| `ReadTransportList($source, $name, $accept, &$fields)` | a repeated query parameter (`?keys[]=a&keys[]=b` or one value); no element is `missing`, a refused element one `type` finding |
| `ReadBodyNullable($body, $name, $accept, &$fields)` | a NULLABLE body value: absent or `null` is `null` |
| `FindUnknownKeys($source, $known, &$fields)` | closes a body: every key the contract does not name is an `unknown` finding, in body order |
| `RebaseFindings($path, $found, &$fields)` | re-labels the findings of a nested payload onto the carrying path (`items[1].qty`) |
| `BuildRequestFindings($fields)` | the collected `{field, reason}` pairs as `InputFindings` (text and key from `DescribeFieldFinding`) |
| `AnswerInvalidRequest($fields, $version = '')` | the one 400 answer with all findings (`AnswerFindings` under the hood), `meta.version` set |

The accept closures (`Handler/Request/Accept/`) decide what a value of a source is and return the typed value or `null`: `TransportStr|Int|Float|Bool|Decimal|Date|DateTime|Time` (a path/query value is a string end to end: validated first, coerced second; `TransportDecimal` keeps the string and takes the anchored pattern as constructor argument) and `BodyStr|Int|Float|Bool|Date|DateTime|Time` (a JSON value keeps its type and is strict; `BodyDateTime` normalises to UTC, `BodyDate`/`BodyTime` hand on a `DateTimeImmutable`).

Two constructor dependencies, both ports, so the package gains no runtime dependency: the six calendar closures (`TransportDate`, `TransportDateTime`, `TransportTime`, `BodyDate`, `BodyDateTime`, `BodyTime`) take a `JardisSupport\Contract\Validation\ValueValidatorInterface` and judge the form with it - pass the `DateTime` validator of `jardissupport/validation` (`new TransportDate(new DateTime())`); `AnswerInvalidRequest` takes the PSR-20 `ClockInterface` (`new AnswerInvalidRequest($clock)`). These classes are therefore not creatable by `Factory::get()` without a registered instance; the readers and all other accept closures are.

```php
$fields = [];
$name = ($this->handle(ReadRequired::class))($body, 'name', new BodyStr(), '', $fields);
$due  = ($this->handle(ReadBodyNullable::class))($body, 'due', new BodyDate($validator), $fields);
($this->handle(FindUnknownKeys::class))($body, ['name', 'due'], $fields);
if ($fields !== []) {
    return (new AnswerInvalidRequest($clock))($fields, $version);   // 400, every fault at once
}
```

## Failure forms on the wire

The envelope is `{status, data, errors, meta}`; the wire contract (`tests/Smoke/Contract/wire-contract.json`) fixes its bytes per status (200, 200-empty, 200-merged, 200-answer-class, 200-datetime-offset (carrier: the process `VoucherOverview`, `vouchers[].createdAt`), 400, 403, 404, 404-rule-subject, 409, 422, 500) and ships with the package. Every 2xx case carries `@outcome` behind `@type`; the bytes of 4xx and 5xx are unchanged. 500 answers `data: {}`. The package produces no 401: the delivery layer answers it (`RequireSession`); the door rejection of `RequireRight` is not made here either. A 403 as a value is `AnswerForbidden`; `MapThrowable` and `BuildFailureOutcome` make none. A node reject with the declared status 401 or 403 stays a flat reject like any other 4xx.

**400** `ValidationFailure`

```json
{"status": 400, "data": {"@type": "validation", "fields": [
  {"field": "email", "reason": "missing", "message": "Field is required.", "messageKey": "validation.missing"},
  {"field": "items[1].qty", "reason": "invalid", "message": "Must be at least 1", "messageKey": "validation.invalid"}]}}
```

The reasons of a field finding are `missing`, `invalid` (validator), `type` and `unknown` (request reader); each is answered with the key `validation.<reason>` and, when the caller delivered no text, its standard text (`Field is required.`, `Field is invalid.`, `Field has an invalid type.`, `Unknown field`). Any other reason is answered as `invalid`. `DescribeFieldFinding` is the one place of this vocabulary.

**403** `Forbidden` (`AnswerForbidden`, `errors` stay empty)

```json
{"status": 403, "data": {"@type": "forbidden", "context": {"right": "order.cancel"}}}
```

**404** `NotFound`

```json
{"status": 404, "data": {"@type": "notFound", "context": {"orderNumber": "ORD-404"}, "messageKey": "order.notFound"}}
```

**409** `Conflict`

```json
{"status": 409, "data": {"@type": "concurrencyConflict", "reason": "stale_write", "aggregate": "PlaceOrder",
  "context": {}, "violated": []}}
```

**422** `RuleViolation`

```json
{"status": 422, "data": {"@type": "ruleViolation", "rule": "OrderMustBeOpen", "messageKey": "order.rule.open",
  "context": {"status": "closed"}}}
```

The `messageKey` a node declared joins the data of a 400/403/404/409 last; the 422 form always carries its own.

## Installation

```bash
composer require jardissupport/response
```

Requires PHP 8.3+, `jardissupport/contracts` ^2.16, `psr/log` and `psr/clock` (see Requirements). The transaction bracket (`jardissupport/repository`) and the process engine (`jardissupport/workflow`) are separate packages the door uses next to this one; this package depends on neither.

## Quick Start

The door of a use case in front of the process engine, the way the generator emits it for a process (classes shown without a namespace). `$this->handle(Class::class, ...named arguments)` resolves a step through the kernel container; `$this->payload()`, `$this->actor()`, `$this->result()`, `$this->transformer()` and `$this->resource()` are the request-response context of the generated handler. The door only calls and branches on what a call returns.

```php
$definition = $this->handle(IssueInvoiceForOrderDefinition::class)();
$input = $this->payload();

// 1. input check: failed() = 400
$findings = ($this->handle(ValidateInput::class, validator: $validator))($input);
if ($findings->failed()) {
    return ($this->handle(AnswerFindings::class))($this->result(), $this->transformer(), $findings);
}

// 2. transaction bracket (jardissupport/repository) around 3. the engine (jardissupport/workflow);
//    $owned = no transaction was open on entry, $outcome = the ProcessOutcome (an AnswerableOutcomeInterface)
try {
    // ... run the process in the bracket, yielding $outcome and $owner ...

    // 4. the answer from the outcome: events, errors, data, status
    return ($this->handle(AnswerOutcome::class))(
        $this->result(),
        $this->transformer(),
        $outcome,
        $definition->getName()
    );
} catch (Throwable $e) {
    // a thrown failure: mapped to its answer (a nested run throws it on) ...
    $answer = ($this->handle(AnswerThrowable::class))(
        $this->result(),
        $this->transformer(),
        $e,
        $owner,
        $definition->getName()
    );
    // ... and the cause logged once by the owner, only for a 5xx
    ($this->handle(LogFailure::class, logger: $this->resource()->logger()))($e, $definition->getName(), $owner, $answer);

    return $answer;
}
```

`$validator` is a `ValidatorInterface` (the generated handler builds an `ObjectValidator` over the validator registry of the process). `TransformResponse` is what `$this->transformer()` returns: it turns the context response into the `DomainResponseInterface`. For a write answer see `AnswerCommand` and `Data/Reference`, for a read answer `AnswerRead` and `Data/ReadResult`.

## Requirements

`php >=8.3`, `jardissupport/contracts ^2.16`, `psr/log ^3.0`, `psr/clock ^1.0`. The request mapper adds no dependency (ports from `contracts`). `AnswerOutcome` needs `AnswerableOutcomeInterface`, shipped since contracts 2.15; the event steps need `Kernel/DomainEventInterface` and `Messaging/MessagingServiceInterface` of `contracts`. Dev: `jardissupport/validation` (the real `DateTime` validator behind the calendar accept closures in the tests), `jardissupport/scheduling`, `jardissupport/factory` (proves that every answer closure is creatable by `handle()`). Never `jardissupport/workflow`.

## Development

Always through `make`: `make install` · `make phpunit` · `make phpstan` · `make phpcs` · `make shell`.
