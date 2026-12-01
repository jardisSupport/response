<?php

declare(strict_types=1);

namespace JardisSupport\Response\Tests\Integration\Event;

use DateTimeImmutable;
use JardisSupport\Contract\Kernel\DomainResponseInterface;
use JardisSupport\Contract\Kernel\EventScope;
use JardisSupport\Contract\Kernel\ResponseStatus;
use JardisSupport\Contract\Messaging\Exception\PublishException;
use JardisSupport\Response\Handler\Event\PublishDomainEvents;
use JardisSupport\Response\Handler\Event\ReadDomainEventEnvelope;
use JardisSupport\Response\Tests\Support\Event\FakeDomainEvent;
use JardisSupport\Response\Tests\Support\Event\InMemoryMessaging;
use JardisSupport\Response\Tests\Support\Log\RecordingLogger;
use JardisSupport\Response\Tests\Support\Outcome\AnswerHarness;
use PHPUnit\Framework\TestCase;

/**
 * The domain events of a successful answer go to the queue, one envelope each; nothing else does.
 *
 * The answers are built the way a door builds them: events collected on the context response, then
 * `TransformResponse`. The messaging port is an in-memory fake that serialises like the messaging adapter.
 * Wire contract: `Fixture/envelope/domainEvent.json` holds the bytes of one envelope.
 */
class PublishDomainEventsTest extends TestCase
{
    private const string FIXTURE = __DIR__ . '/../../Fixture/envelope/domainEvent.json';

    public function testASuccessHandsOverExactlyItsDomainEventsInOrder(): void
    {
        $messaging = new InMemoryMessaging();
        $answer = $this->answer(null, [
            [$this->event('orderPlaced', 'e-1'), EventScope::Domain],
            [$this->event('stockReserved', 'e-2'), EventScope::Internal],
            [$this->event('orderConfirmed', 'e-3'), EventScope::Domain],
        ]);

        (new PublishDomainEvents())($answer, $messaging, 'orders', 'tenant-a');

        $this->assertCount(2, $messaging->published);
        $this->assertSame(['orders', 'orders'], array_column($messaging->published, 'topic'));
        $this->assertSame(
            ['orderPlaced', 'orderConfirmed'],
            array_map(static fn(array $sent): mixed => $sent['message']['event'], $messaging->published)
        );
        $this->assertSame(
            ['event', 'eventId', 'occurredAt', 'tenant', 'data'],
            array_keys($messaging->published[0]['message'])
        );
    }

    public function testDomainEventsOfEverySuccessStatusAreHandedOver(): void
    {
        foreach ([ResponseStatus::Created, ResponseStatus::NoContent] as $status) {
            $messaging = new InMemoryMessaging();
            $answer = $this->answer($status, [[$this->event('orderPlaced', 'e-1'), EventScope::Domain]]);

            (new PublishDomainEvents())($answer, $messaging, 'orders', null);

            $this->assertCount(1, $messaging->published, (string) $status->value);
        }
    }

    public function testAFailedAnswerHandsOverNothing(): void
    {
        foreach ([ResponseStatus::ValidationError, ResponseStatus::NotFound, ResponseStatus::RuleViolation, ResponseStatus::InternalError] as $status) {
            $messaging = new InMemoryMessaging();
            $answer = $this->answer($status, [[$this->event('orderPlaced', 'e-1'), EventScope::Domain]]);

            (new PublishDomainEvents())($answer, $messaging, 'orders', 'tenant-a');

            $this->assertSame([], $messaging->published, (string) $status->value);
        }
    }

    public function testWithoutMessagingNothingIsHandedOverAndNothingThrown(): void
    {
        $answer = $this->answer(null, [[new \stdClass(), EventScope::Domain]]);

        $this->assertNull((new PublishDomainEvents())($answer, null, 'orders', 'tenant-a'));
    }

    public function testAnAnswerWithoutDomainEventsHandsOverNothing(): void
    {
        $messaging = new InMemoryMessaging();
        $answer = $this->answer(null, [[$this->event('stockReserved', 'e-2'), EventScope::Internal]]);

        (new PublishDomainEvents())($answer, $messaging, 'orders', 'tenant-a');

        $this->assertSame([], $messaging->published);
    }

    public function testADomainEventWithoutTheInterfaceIsAProgrammingErrorBeforeAnythingLeaves(): void
    {
        $messaging = new InMemoryMessaging();
        $answer = $this->answer(null, [
            [$this->event('orderPlaced', 'e-1'), EventScope::Domain],
            [new \ArrayObject(), EventScope::Domain],
        ]);

        try {
            (new PublishDomainEvents())($answer, $messaging, 'orders', 'tenant-a');
            $this->fail('a domain event without DomainEventInterface must not pass');
        } catch (\LogicException $error) {
            $this->assertStringContainsString('ArrayObject', $error->getMessage());
        }
        $this->assertSame([], $messaging->published);
    }

    public function testAnInternalEventWithoutTheInterfaceIsNoneOfTheStepsBusiness(): void
    {
        $messaging = new InMemoryMessaging();
        $answer = $this->answer(null, [
            [new \ArrayObject(), EventScope::Internal],
            [$this->event('orderPlaced', 'e-1'), EventScope::Domain],
        ]);

        (new PublishDomainEvents())($answer, $messaging, 'orders', 'tenant-a');

        $this->assertCount(1, $messaging->published);
    }

    public function testARefusingQueueLeavesTheAnswerAndIsLogged(): void
    {
        $logger = new RecordingLogger();
        $answer = $this->answer(null, [
            [$this->event('orderPlaced', 'e-1'), EventScope::Domain],
            [$this->event('orderConfirmed', 'e-3'), EventScope::Domain],
        ]);
        $before = [$answer->getStatus(), $answer->getData(), $answer->getEvents()];

        (new PublishDomainEvents($logger))($answer, new InMemoryMessaging(InMemoryMessaging::REFUSE), 'orders', null);

        $this->assertTrue($answer->isSuccess());
        $this->assertSame($before, [$answer->getStatus(), $answer->getData(), $answer->getEvents()]);
        $this->assertCount(2, $logger->records, 'every miss is logged, the remaining events are still tried');
        $this->assertSame('error', $logger->records[0]['level']);
        $this->assertSame(
            ['topic' => 'orders', 'event' => 'orderPlaced', 'eventId' => 'e-1'],
            $logger->records[0]['context']
        );
    }

    public function testAThrowingQueueIsLoggedWithItsCauseAndNotThrownOn(): void
    {
        $logger = new RecordingLogger();
        $answer = $this->answer(null, [[$this->event('orderPlaced', 'e-1'), EventScope::Domain]]);

        (new PublishDomainEvents($logger))($answer, new InMemoryMessaging(InMemoryMessaging::THROW), 'orders', null);

        $this->assertTrue($answer->isSuccess());
        $this->assertCount(1, $logger->records);
        $this->assertInstanceOf(PublishException::class, $logger->records[0]['context']['exception']);
        $this->assertSame('e-1', $logger->records[0]['context']['eventId']);
    }

    public function testWithoutALoggerOrWithAFailingOneAMissIsStillNotThrownOn(): void
    {
        $answer = $this->answer(null, [[$this->event('orderPlaced', 'e-1'), EventScope::Domain]]);
        $throwing = new InMemoryMessaging(InMemoryMessaging::THROW);

        $this->assertNull((new PublishDomainEvents())($answer, $throwing, 'orders', null));
        $this->assertNull((new PublishDomainEvents(new RecordingLogger(true)))($answer, $throwing, 'orders', null));
    }

    public function testTheHandedOverBytesAreTheWireContract(): void
    {
        $messaging = new InMemoryMessaging();
        $event = new FakeDomainEvent(
            'orderPlaced',
            '0193f2a4-6b1e-7c3d-9a40-1f2e3d4c5b6a',
            new DateTimeImmutable('2026-01-15T10:30:00+00:00'),
            ['orderNumber' => 'ORD-1', 'total' => 12.5, 'lines' => [['sku' => 'A-1', 'quantity' => 2]]]
        );

        (new PublishDomainEvents())(
            $this->answer(null, [[$event, EventScope::Domain]]),
            $messaging,
            'orders',
            'tenant-a'
        );

        $this->assertSame(file_get_contents(self::FIXTURE), $messaging->published[0]['bytes']);
    }

    public function testAHandedOverEnvelopeReadsBackToNameDataAndTenant(): void
    {
        $messaging = new InMemoryMessaging();
        $at = new DateTimeImmutable('2026-01-15T10:30:00+02:00');
        $payload = ['orderNumber' => 'ORD-1', 'lines' => [['sku' => 'A-1', 'quantity' => 2]]];

        (new PublishDomainEvents())(
            $this->answer(null, [[new FakeDomainEvent('orderPlaced', 'e-1', $at, $payload), EventScope::Domain]]),
            $messaging,
            'orders',
            'tenant-a'
        );
        $read = (new ReadDomainEventEnvelope())(
            json_decode($messaging->published[0]['bytes'], true, 512, JSON_THROW_ON_ERROR)
        );

        $this->assertSame('orderPlaced', $read->eventName());
        $this->assertSame($payload, $read->data());
        $this->assertSame('tenant-a', $read->tenant());
        $this->assertSame('e-1', $read->eventId());
        $this->assertEquals($at, $read->occurredAt());
        $this->assertSame('+02:00', $read->occurredAt()->format('P'));
    }

    /**
     * @param list<array{0: object, 1: EventScope}> $events
     */
    private function answer(?ResponseStatus $status, array $events): DomainResponseInterface
    {
        $result = AnswerHarness::result('order')->setData(['orderNumber' => 'ORD-1']);
        foreach ($events as [$event, $scope]) {
            $result->addEvent($event, $scope);
        }

        return (AnswerHarness::transform())($result, $status);
    }

    private function event(string $name, string $id): FakeDomainEvent
    {
        return new FakeDomainEvent($name, $id, new DateTimeImmutable('2026-01-15T10:30:00+00:00'), ['n' => 1]);
    }
}
