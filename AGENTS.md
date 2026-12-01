# jardissupport/response

Response building for one request-response use case: response objects (`ContextResponse`, `DomainResponse`), failure forms (400 `ValidationFailure`, 403 `Forbidden`, 404 `NotFound`, 409 `Conflict`, 422 `RuleViolation`), the `data` of the response envelope `{status, data, errors, meta}`, read answers and write answers (`ReadResult`, `Reference`), and reading the answer of another Jardis domain back into a response (`DecodeAnswer`). The door steps (input validation, failure mapping, cause logging), the answer closures (`Answer*`) and the hand-over of domain events to a queue with its reader (`Handler/Event/*`) are part of the package. Details: `README.md`, https://docs.jardis.io/en/support/response

## Layout (`src/`)

- `Data/` — `DomainEventEnvelope` (a domain event read back from a queue; the five key names of the wire form), `ReadResult`, `LazyCount` (the one mutable count cell behind the lazy `ReadResult` forms), `Reference`, `RuleResult`, `InputFindings`, `MappedFailure`, `Failure/*` (the five failure forms behind `FailureForm`), `Response/*` (`ContextResponse`, `DomainResponse`)
- `Handler/` — one closure class per concern with exactly one public entry point (`__invoke`): `Door/` (`ValidateInput`, `RequireResource`), `Event/` (`PublishDomainEvents`: the domain events of a successful answer to a queue, the one place the package sends; `ReadDomainEventEnvelope`: the counterpart), `Answer/` (`AnswerFindings`, `AnswerForbidden`, `AnswerNotFound`, `AnswerRuleViolation`, `AnswerOutcome`, `AnswerThrowable`, `AnswerCommand`, `AnswerRead`, `AnswerInvalidRequest`), `Request/` (request mapper: `ReadRequired`, `ReadBodyNullable`, `ReadTransportOptional`, `ReadTransportList`, `FindUnknownKeys`, `RebaseFindings`, `BuildRequestFindings`, `Accept/*`), `Failure/` (payload builders, `BuildFailureForm`, `BuildFailureOutcome`, `DescribeFieldFinding`, `MapThrowable`, `LogCause`, `LogFailure`), `Response/` (`BuildResponseData`, `DecodeAnswer`, `RequireLosslessBody` (fails closed: no regex, a scan that cannot finish refuses the body), `TransformResponse`, `ProjectAnswer`, `ProjectRows`, `ReshapeAnswer`, `ProjectAnswerRows`)
- `Exception/` — `ConfigurationException`, `NoJardisAnswerException`, `NoDomainEventEnvelopeException` (all `final`, extend `\RuntimeException`)

## Commands (always `make`)

`make phpunit` · `make phpunit-coverage` · `make phpstan` · `make phpcs` · `make install` · `make shell`

## Rules

- Closure-Orchestrator: atomic closure classes (one public `__invoke`), no logic in composing classes
- Everything is `final` except the two response objects `ContextResponse` and `DomainResponse`; constructor injection, no static state; the clock is an injected PSR-20 `ClockInterface`
- Arrow rule: nothing in `src/` or `tests/` imports the process engine namespace (`workflow`); the engine side in tests is a stand-in
- Tests are integration tests; mock ports only, no assertion weakening
- Events leave the package in exactly one place, `Handler/Event/PublishDomainEvents` (only a successful answer, only `EventScope::Domain`, a failing queue is logged, never thrown on); nothing dispatches in process (`StructureTest`)
- The wire contract `tests/Smoke/Contract/wire-contract.json` is the one `tests/` path that ships; changing it is a breaking change of the wire (major version) and needs a decision
- The domain core never imports response classes, with exactly one exception: hand-written code that reads the answer of another Jardis domain may use `Handler/Response/DecodeAnswer` (body text and status code in, `DomainResponseInterface` out) and its exception `Exception/NoJardisAnswerException`. Nothing else of the package is open to domain code
