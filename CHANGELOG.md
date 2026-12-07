# Changelog

All notable changes to `jardissupport/response` are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
versioning follows [SemVer](https://semver.org/).

## 4.7.0 — 2026-12-07

### Added
- `Handler/Response/ProjectRows` takes object rows next to array rows: the public properties of an object are the keys of the row (`get_object_vars` from outside the class), a property that is not public or not initialised counts as missing and fails as before with `\UnexpectedValueException` naming the row index and the field. The result stays `list<array<string, mixed>>`; the row object is not changed. Array rows and object rows may stand in one list. `ProjectAnswerRows` cuts object rows of a named field the same way (it delegates to `ProjectRows`).
- Tests: `ProjectRowsTest` (object rows, mixed list, protected property, uninitialised property), `ProjectAnswerRowsTest` (object rows of a named field).

### Changed
- The message for a row that cannot be cut reads `Row N is neither an array nor an object (<type>).` (was `Row N is not an array (<type>).`); exception class and occasion are the same for scalars and `null`.

### Unchanged
- Signatures (`__invoke(array $rows, string ...$fields): array`), the behaviour for array rows, the wire contract, `composer.json` apart from the version. Minor, additive.

## 4.5.2 — 2026-11-25

### Changed
- Docs only, `src/`, `tests/` and `composer.json` unchanged.
- Component skill split into an index (`SKILL.md`, 10 KB instead of 32 KB) plus five flat `reference/` leaves behind a navigation table; content is unchanged. After a context compaction an assistant keeps only the first 5,000 tokens of a skill, so the tail of the former single file was lost.
- Mapping tables state that an empty `data` part is `[]` in PHP and `{}` on the wire, and that after a `TransientConflictException` the caller repeats the unit of work, not the package.

## 4.5.1 — 2026-11-25

### Changed
- Docs only, `src/`, `tests/` and `composer.json` unchanged.
- Component skill: version line, description and triggers state 4.5 and the failure forms 400/403/404/409/422; the failure table gains the 403 `Forbidden` row; the lazy `ReadResult` forms are marked as released with 4.5.0; the door example no longer says that no 403 is made at all (`AnswerForbidden` answers it as a value).
- `AGENTS.md`: five failure forms, `AnswerForbidden` in the layout, `final` rule names the two response objects that are not final. `README.md`: stale "in preparation" status line dropped, the declared `messageKey` joins a 403 too.

## 4.5.0 — 2026-11-23

### Added
- `Data/ReadResult::ofCountedList(array $items, \Closure $count): self` and `ofCappedCountedList(array $items, \Closure $count, int $cap): self`: the lazy sisters of `ofList` and `ofCappedList`. `$count` is a `Closure(): int`; it runs at the first `total()` (capped form: first `total()` or `isCapped()`), at most once, and its number is kept; a result that is never asked for its total never runs it. The check of `ofList` (total smaller than the number of items throws `\InvalidArgumentException`) is made at the first read of the total; the check of `ofCappedList` (cap smaller than the items) stays at construction. In the capped form `total()` and `isCapped()` come from the one count. A closure that throws keeps nothing: the next read asks again.
- `Data/LazyCount` (`final`, `__invoke(): int`): the one mutable cell behind the lazy forms, so that `ReadResult` stays `final readonly`. The package holds 70 classes (was 69).
- Tests: `ReadResultTest` (never called without a read, exactly once over repeated reads, total check at the first read, capped with and without exceeding the cap, throwing closure); the class lists of `ResponseStructureTest` and `DecouplingTest` follow the new class and signatures.

### Unchanged
- `ofList`, `ofCappedList`, `ofOne` and every read method of `ReadResult` (signature and behaviour), the wire contract, `composer.json` (no new dependency). Minor, additive.

## 4.4.0 — 2026-11-17

### Added
- `Data/ReadResult::ofCappedList(array $items, int $counted, int $cap): self` and `isCapped(): bool`: a list whose count stops at a cap. `counted <= cap`: `total()` is the exact `counted`, `isCapped()` false; `counted > cap`: `total()` is `cap`, `isCapped()` true. A `cap` smaller than the number of items throws `\InvalidArgumentException`. `ofList` and `ofOne` are unchanged, `isCapped()` is false there.
- `Handler/Answer/AnswerForbidden` (`final`, `MESSAGE_KEY = 'forbidden'`): answers 403 as a value, not as an exception, in the way of `AnswerNotFound` - `data` is `{@type: forbidden, context}`, `errors` stays empty. It is not the door rejection of the delivery layer (`RequireRight`). With it `Data/Failure/Forbidden` (403 failure form), `Handler/Failure/ForbiddenPayload` and a `forbidden` branch in `BuildResponseData`. `MapThrowable` and `BuildFailureOutcome` still make no 403. The package holds 69 classes (was 66).
- Tests: `ReadResultTest` (capped list), `AnswerBehaviourTest` (403), the case `403` in `tests/Smoke/Contract/wire-contract.json` and `WireContractTest`; the class lists `ResponseStructureTest`, `FactoryCreatableTest`, `DecouplingTest` and the case count of `DecodeAnswerTest` follow the new classes and the twelfth case.

### Unchanged
- The eleven existing cases of `wire-contract.json` (byte-identical), every existing class and signature, `composer.json` (no new dependency). Additive.

## 4.3.0 — 2026-11-13

### Added
- `Handler/Response/DecodeAnswer`: `__invoke(string $body, int $status): DomainResponseInterface`, optional constructor argument `RequireLosslessBody` (`new DecodeAnswer()` is enough) - reads the answer of another Jardis domain (body text and status code, no HTTP message type) back into a `DomainResponseInterface`, the counterpart of the builders of the envelope `{status, data, errors, meta}`. A 204 without a body answers an empty response with status 204. Every other status needs a JSON body with the four keys, `data`, `errors` and `meta` as objects, and the `status` of the envelope equal to the given status. `data` and `meta` come back as arrays (nested objects too); only an empty object stays an object, so it is written as `{}` again. `errors` comes back in the contract type (a list of texts per key: a text becomes a list with one entry, any other value its JSON text). The response carries no events. Round trip envelope bytes -> `DecodeAnswer` -> response -> envelope bytes is byte-identical for the eleven cases of `wire-contract.json`, in the form of the file and in the compact form of `jardiscore/app`; 201 and 204 round trip too. 401 and 403 are excluded from byte equality: the delivery layer of a domain writes `errors` there as texts and objects, which the reader normalises.
- `Handler/Response/RequireLosslessBody`: `__invoke(string $body): void`, `final` - refuses a valid JSON body that `json_decode` would read with a loss: an integer beyond 64 bits (would become a float: other value, other type), a number with a non-zero mantissa that underflows to `0.0` (`1e-400`; the border is the zero: `0`, `0.0`, `-0.0`, `0e-400`, `1e-300`, `5e-324` and numbers rounded in their last digits such as `0.1000000000000000055511151231257827` are no loss) and a key twice in one object (would keep only the last value), at any depth and anywhere in the body (envelope, `data`, `meta`, `errors`, a fifth key). It reads the token stream, so a string value is one token and numbers or keys inside it are never looked at; the walk is linear (`strspn`/`strcspn`, no regular expression), so no backtrack, JIT-stack or recursion limit can end it half way - a body it cannot walk to the end (string or container left open) is refused, never accepted (fail closed); keys are compared after their escapes are resolved, by bytes (`"a"` and `"A"` are two keys, `"a"` and `"\u0061"` one). `PHP_INT_MAX`, `PHP_INT_MIN` and numbers written with a fraction or exponent (`1.5`, `1e3`, `1.0`, `1e19`) stay as they were. `DecodeAnswer` takes it as an optional constructor argument (`new DecodeAnswer()` stays valid).
- `Exception/NoJardisAnswerException`: `final`, extends `\RuntimeException` - raised by `DecodeAnswer` when body and status are not the answer of a Jardis domain (not JSON, a key of the envelope missing, HTTP status differs from the `status` of the envelope, a status outside `ResponseStatus` such as 502 or 302, a 204 with a body, a number without a JSON form such as `1e999` or `-1e999` at any depth of `data`, `meta` and `errors`, a key of `errors` that is a number, an object at any depth of `data` or `meta` whose keys are `0`, `1`, ... without a gap, a key with a leading NUL byte at any depth, an integer beyond 64 bits such as `99999999999999999999` or `-9223372036854775809`, a number that underflows to zero such as `1e-400` and a key twice in one object such as `{"a":1,"a":2}` anywhere in the body). Class invariant: whatever `DecodeAnswer` returns without this exception can be written into the envelope again without an exception (compact form and form of the file); it is held by one rule per object and one check per value, at every depth, not per field or path, and nesting beyond the decoder depth of 512 was already refused. The caller treats it as a transport failure. The package holds 66 classes (was 63).
- Tests: `tests/Integration/Response/DecodeAnswerTest` (including the property "answered without exception -> written back without exception" over every case of the wire contract, the counterpart and hostile values); the bytes of the counterpart for 201, 401, 403 and 405 as `tests/Fixture/Counterpart/*.json` (read from the delivery layer `jardiscore/app` v3.3.1) with their origin in `ORIGIN.md`.

### Unchanged
- Every existing class and signature, `composer.json` (no new dependency), `tests/Smoke/Contract/wire-contract.json` (byte-identical). Minor, additive.

## 4.2.3 — 2026-11-06

### Changed
- Wire contract (`tests/Smoke/Contract/wire-contract.json`), class A of the builder (a rule node whose subject cannot be loaded): case `422` is now a real rule verdict (`rule` `VoucherIsRedeemable`, message key `sales.voucherNotRedeemable`, context `amount`); new case `404-rule-subject` - the subject of the rule is unknown, the answer is a declared `404` (`@type` `notFound`, context `voucherCode`, message key `sales.voucher.notFound`), never a verdict of the rule. The other nine cases are byte-identical. `src/` unchanged: the failure forms already answer both shapes; only the proof files (`WireContractTest`, `AnswerWireBytesTest`) carry the two cases. Released as a patch by decision of Rolf 2026-11-06 (the change fixes what a generated handler answers for an unknown rule subject, it adds no behaviour to the package).

## 4.2.1 — 2026-11-03

### Changed
- Docs only, `src/` unchanged: the version line and the `BuildResponseData` table of the component skill state that a process 2xx answer carries `@outcome` as its first field (set by `MarkOutcome` of `workflow`) and that a `Reference` answers `@type` + identifier (root + children).

## 4.2.0 — 2026-11-02

### Added
- `Handler/Response/ProjectOutcome`: `__invoke(DomainResponseInterface $response, array $forms): DomainResponseInterface` - `$forms` maps an outcome name to its `OutcomeForm`; the 2xx answer keeps `@type`, `@outcome` and exactly the fields of the form that ran, in the order of the form (a field of another form is gone, a missing field is not added), and its list rows are cut by the form's row cuts. Composes `ReshapeAnswer` and `ProjectAnswerRows`, knows no outcome or field name of its own. Every answer that is not 2xx comes back as the very same instance; a 2xx answer without `@outcome` or with an outcome without a form raises `ConfigurationException`. `ProjectOutcome::KEY` is `'@outcome'` - the same literal as `MarkOutcome::KEY` of the `workflow` package.
- `Data/Response/OutcomeForm`: readonly value `fields` (list of field names in wire order) and `rowCuts` (field => row keys). The package holds 63 classes (was 61). It carries no wire types - the projection of values to the wire stays the caller's step through `ProjectWire` of the data package.

### Unchanged
- `ProjectAnswer` (signature and behaviour). Minor, additive.

### Changed
- Wire contract: 2xx answers carry `@outcome` behind `@type` (`tests/Smoke/Contract/wire-contract.json`, the five 2xx cases; 4xx/5xx bytes unchanged).

## 4.1.0 — 2026-10-28

### Added
- `Handler/Response/ReshapeAnswer`: `__invoke(DomainResponseInterface $response, \Closure $step): DomainResponseInterface` - reshapes the `data` of a 2xx answer with the step of the caller; status, errors, metadata and the events of every scope are carried over, every answer that is not 2xx comes back as the very same instance (the step is not called). The closure knows no field name.
- `Handler/Response/ProjectAnswerRows`: `__invoke(DomainResponseInterface $response, array $cuts): DomainResponseInterface` - `$cuts` maps a field of the answer data to the row keys of that list; each field is cut with `ProjectRows` (a row that lacks a named key throws `\UnexpectedValueException`, as there). A field that is not in the data or is `null` is skipped without error; non-2xx comes back as the same instance. Built on `ReshapeAnswer`.
- `Handler/Door/RequireResource`: `__invoke(?object $resource, string $name): object` - door step; `null` raises `ConfigurationException` with `Required resource "<name>" is not provided by the kernel`, otherwise the very same object comes back. The package holds 61 classes (was 58).

### Changed
- `ProjectAnswer` rebuilds the answer through `ReshapeAnswer` (constructor injection with a default instance, decorator); behaviour and `__invoke` signature are unchanged, the constructor is new and optional.

### Unchanged
- The wire: `wire-contract.json` is byte-for-byte unchanged.

## [4.0.0] - 2026-10-25

### Breaking
- Wire contract: the carrier of the case `200-datetime-offset` in `wire-contract.json` changes from the process `Login` (`expiresAt`) to the process `VoucherOverview` (`vouchers[].createdAt`), because `Login` answers after RFC 6749 section 5.1 without an instant. The rule is unchanged: an instant with a non-UTC offset (`2026-01-15T12:45:00+02:00`) leaves the door in UTC (`2026-01-15T10:45:00+00:00`). The case now carries `process` `VoucherOverview`, the data `{@type: voucherOverview, vouchers: [{voucherCode, amount, note, issuedBy, issuerId, createdAt}]}` and `meta.contexts` `["VoucherOverviewHandler"]`; `provenance.source` names the builder commit of the carrier. A consumer that pins the file must pin the new bytes.

### Unchanged
- The other 9 cases (200, 200-empty, 200-merged, 200-answer-class, 400, 404, 409, 422, 500) are byte-for-byte unchanged. No class, no signature and no behaviour of `src/` changes.

## [3.0.0] - 2026-10-25

### Breaking
- The package no longer produces a 401 or a 403. The right of a route is decided by the delivery layer before the domain runs (`jardiscore/app` 3.0: `RequireSession` answers 401, `RequireRight` answers 403), so the answer forms of the actor leave the package.
- Removed: `Data/Failure/Forbidden`, `Handler/Failure/ForbiddenPayload` and the 403 arm of `BuildFailureForm` (status 403 has no failure form any more: `null`, like every other status without a form), and the 403 form of `BuildResponseData` (`{@type: forbidden, context, messageKey}`). The package holds 58 classes (was 61).
- Removed: `Handler/Answer/AnswerUnauthorized` (with `MESSAGE_KEY` `process.actorMissing`). Migration: a missing session is answered by `RequireSession` of the delivery layer; where a node must reject with 401 (for example a failed login), it rejects with the declared status 401 and a declared key - the reject stays flat like any other 4xx (`{messageKey}`), as before.
- `MapThrowable` no longer knows `AccessDeniedExceptionInterface`: a thrown access denial is an unknown failure - the owner answers 500 (empty object), a nested run throws it on. Migration: the denial is decided in the delivery layer (`RequireRight` in `jardiscore/app` 3.0), not thrown in the domain.

### Changed
- Wire contract: the cases `401`, `403-query` and `403-process` are removed from `wire-contract.json`; the 10 remaining cases (200, 200-empty, 200-merged, 200-answer-class, 200-datetime-offset, 400, 404, 409, 422, 500) are byte-for-byte unchanged, only the `provenance` text lost the naming of the 403 cases. A consumer that pins the file must pin the new bytes.
- A node reject with the declared status 401 or 403 answers the flat context plus the declared key (`BuildResponseData`, "other 4xx declared"), pinned by tests with the bytes of the 401 envelope.
- `jardissupport/contracts ^2.16` is unchanged (the marker `AccessDeniedExceptionInterface` is deprecated there since 2.17.0 and unused here).

## [2.0.0] - 2026-10-23

### Breaking
- `Handler/Door/CheckActor` is removed. The actor is no longer a product of the process definition: the generated door reads it from the request (`$this->actor()`), and a missing session is answered by the delivery layer (`RequireSession`), so the door step `CheckActor(bool $required, ?object $actor): bool` has no caller. Migration: delete the call and the `use`; where a door still needs to answer 401, call `AnswerUnauthorized` directly.
- `AnswerUnauthorized` no longer refers to `CheckActor`: the constant `MESSAGE_KEY` (value `process.actorMissing`, unchanged) now lives in `AnswerUnauthorized`. Migration: `CheckActor::MESSAGE_KEY` becomes `AnswerUnauthorized::MESSAGE_KEY`.

### Unchanged
- The wire: all 13 cases of `wire-contract.json` are byte-for-byte unchanged, among them `401` (`data: {}`, `errors: {}`; the message key stays off the wire) and `403-query`/`403-process`. `MapThrowable` (403 for `AccessDeniedExceptionInterface`), `ProjectAnswer` and `ProjectRows` are untouched.
- Pairs with `jardissupport/workflow` 5.0.0 (the actor leaves the process engine as well).

## [1.6.0] - 2026-10-22

### Added
- `Handler/Response/ProjectRows`: cuts every row of a list down to the outer contract of the list. `__invoke(array $rows, string ...$fields): array` (`list<array<string, mixed>>`) - each row keeps exactly the named keys in the order of `$fields`, nothing is added, a `null` value stays `null`. Deliberate difference to `ProjectAnswer`: a named key a row does not carry is drift, not tolerance - `\UnexpectedValueException` with the row index and the field (the door answers it through `MapThrowable` as 500); the same for `$rows` that are no list and for a row that is no array. A cut without any field throws `\InvalidArgumentException` (fail closed). The closure knows no field name of its own. Additive, `ProjectAnswer` is unchanged.

## [1.5.0] - 2026-10-21

### Added
- Failure form 403: `Data/Failure/Forbidden` (`messageKey`, `context`, status `ResponseStatus::Forbidden`), built by `Handler/Failure/ForbiddenPayload` and mapped by `BuildFailureForm`. `BuildResponseData` answers it as `{@type: forbidden, context, messageKey}` (an empty `context` as `{}`).
- `MapThrowable` maps `JardisSupport\Contract\Kernel\AccessDeniedExceptionInterface` to 403 with the `getMessageKey()` and `getContext()` of the exception - for the owner and for a nested run alike, never thrown on.
- Wire contract: two new cases `403-query` and `403-process`; the 11 existing cases are byte-for-byte unchanged (the `provenance` text names the new cases). Because the file gains cases, this is a minor addition of the wire, no change of an existing byte.
- Needs `jardissupport/contracts` 2.16 (ships `AccessDeniedExceptionInterface`); the `require` is raised to `^2.16`.

### Changed
- A node reject with the declared status 403 now answers the form (`{@type: forbidden, context, messageKey}`) instead of the flat context plus the declared key. Before, 403 had no form.

## [1.4.0] - 2026-10-21

### Added
- Request mapper, moved from `jardiscore/app` (behaviour unchanged, no PSR-7, no router): `Handler/Request/{ReadRequired, ReadBodyNullable, ReadTransportOptional, ReadTransportList, FindUnknownKeys, RebaseFindings, BuildRequestFindings}`, the 15 accept closures `Handler/Request/Accept/{Body,Transport}*` and the 400 answer `Handler/Answer/AnswerInvalidRequest`. They read the path/query values and the decoded JSON body as arrays, collect every fault (`missing`, `type`, `unknown`) and answer 400 through `AnswerFindings`. Decoding the body, building the server request and resolving the class version stay in `jardiscore/app`.
- No new runtime dependency: the six calendar accept closures (`TransportDate`, `TransportDateTime`, `TransportTime`, `BodyDate`, `BodyDateTime`, `BodyTime`) take a `JardisSupport\Contract\Validation\ValueValidatorInterface` in the constructor (the `DateTime` validator of `jardissupport/validation` judges the form), `AnswerInvalidRequest` takes a PSR-20 `ClockInterface`. Both constructor parameters are required (the former `jardiscore/app` classes created the validator and `SystemClock` themselves); the classes are therefore not creatable by `Factory::get()` without a registered instance.
- Tests for all 23 classes, the 400 envelope pinned against the fixture `tests/Fixture/envelope/route/s2-400.json`.

## [1.3.0] - 2026-10-21

### Added
- `Handler/Response/ProjectAnswer`: cuts an answer down to its outer contract. `__invoke(DomainResponseInterface $response, string ...$fields): DomainResponseInterface` - a 2xx answer keeps `@type` plus exactly the named fields that exist in its data (order as in the data, a missing field is not added, an unknown name is no error); status, errors, metadata and the events of every scope pass through unchanged. Any other status comes back as the same instance. An empty field list leaves only `@type`. The closure knows no field name of its own.

## [1.2.0] - 2026-10-21

### Added
- `Handler/Failure/DescribeFieldFinding` knows the four reasons of a field finding - `missing`, `invalid` (validator) and `type`, `unknown` (request reader) - each with its standard text (`Field has an invalid type.`, `Unknown field`) and the key `validation.<reason>`; any other reason is answered as `invalid`. New constants `REASON_TYPE`, `REASON_UNKNOWN`, `TEXT_TYPE`, `TEXT_UNKNOWN`. A text the caller delivered stays untouched.
- Answer closures in `Handler/Answer/` - the door answers by calls only: `AnswerFindings` (400), `AnswerUnauthorized` (401), `AnswerNotFound` (404), `AnswerRuleViolation` (422), `AnswerOutcome` (Domain events, errors, data and status of a process outcome, read through `JardisSupport\Contract\Kernel\AnswerableOutcomeInterface`), `AnswerThrowable` (maps a thrown failure, logs nothing), `AnswerCommand` (write answer from a `Reference`), `AnswerRead` (single read). Each is creatable without constructor arguments (`$this->handle(X::class)`); collaborators are constructor defaults. Bytes equal the hand-assembled sequence of the generated doors (pinned against `wire-contract.json` and the envelope fixtures).
- `Handler/Failure/LogFailure`: the logging step of a door as its own closure - writes the cause (`LogCause`) only when the caller owns the run and the answer is a 5xx; the owner is a `bool` parameter (no dependency on `repository`).
- `Data/Reference` carries the wire name of the business identifier (third constructor parameter `$identifier`, default `id`, `identifier()`); child references are answered under their keys (a single child as scalar or `null`, a child list as a list). `BuildResponseData` answers a `Reference` as `{@type, <identifier>: <root>, <children>}`.
- `Data/RuleResult`: the outcome of a rule invocation (`pass()` / `reject(rule, messageKey, context)`), answered as 422 by `AnswerRuleViolation`.
- `Data/InputFindings::failed()`: true when at least one field failed, so a door branches on a call instead of comparing `fields`.
- Needs `jardissupport/contracts` 2.15 (ships `AnswerableOutcomeInterface`); the `require` is raised to `^2.15`.
- `jardissupport/factory` as dev dependency (answer closures are created through the container in the tests).

## [1.1.0] - 2026-10-20

### Added
- Wire contract case `200-answer-class` in `tests/Smoke/Contract/wire-contract.json` (11 cases): `Answer::Merged` with a process answer class (`jardissupport/workflow` 4.1 `ProcessDefinition::answerResponse`) - the union of all nodes is projected onto the declared fields, foreign data of the last node (e.g. a sub-process) falls away.

## [1.0.0] - 2026-10-19

### Added
- Package scaffold (Docker, Makefile, QA configuration, CI).
- Response objects `ContextResponse`, `DomainResponse` and `TransformResponse`.
- Failure forms `ValidationFailure`, `NotFound`, `Conflict`, `RuleViolation` with their payload builders and `BuildFailureForm`.
- `ReadResult`, `Reference` and `ConfigurationException`.
- Wire contract `tests/Smoke/Contract/wire-contract.json` (shipped with the package).
- Door steps `Handler/Door/ValidateInput` (result `Data/InputFindings`, valid when `fields === []`) and `Handler/Door/CheckActor` (`bool`, `false` = 401).
- `Handler/Failure/MapThrowable` with the owner rule (`$owner = true` answers 409/400/500, `$owner = false` throws only the stale write and 5xx causes on, every 4xx is mapped), result `Data/MappedFailure`; it catches the contracts markers `ConcurrencyConflictExceptionInterface` (409) and `ValidationExceptionInterface` (400).
- `Handler/Failure/LogCause` (`__invoke(\Throwable, string $process): void`, a failing logger is swallowed; a cause carrying the contracts marker `ReportedFailureExceptionInterface` - already reported where it arose, e.g. the `CalleeFailureException` of a 5xx from an inner door - is skipped, so a cause is never logged twice) and `Handler/Failure/BuildFailureOutcome` (`FailureForm|\stdClass`).
- `Handler/Response/BuildResponseData` takes status, response, declared message key and process name; no wire projection.
- `DescribeFieldFinding` constants are typed `public const string`.
- Skill `support-response`.
