<?php

declare(strict_types=1);

namespace JardisSupport\Response\Tests\Integration\Event;

use JardisSupport\Response\Exception\NoDomainEventEnvelopeException;
use JardisSupport\Response\Handler\Event\ReadDomainEventEnvelope;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A consumer reads the envelope of a domain event from the decoded message; what is not one is refused.
 */
class ReadDomainEventEnvelopeTest extends TestCase
{
    private const string FIXTURE = __DIR__ . '/../../Fixture/envelope/domainEvent.json';

    public function testTheWireContractReadsBackCompletely(): void
    {
        $read = (new ReadDomainEventEnvelope())($this->fixture());

        $this->assertSame('orderPlaced', $read->eventName());
        $this->assertSame('0193f2a4-6b1e-7c3d-9a40-1f2e3d4c5b6a', $read->eventId());
        $this->assertSame('2026-01-15T10:30:00+00:00', $read->occurredAt()->format(DATE_ATOM));
        $this->assertSame('tenant-a', $read->tenant());
        $this->assertSame(
            ['orderNumber' => 'ORD-1', 'total' => 12.5, 'lines' => [['sku' => 'A-1', 'quantity' => 2]]],
            $read->data()
        );
    }

    public function testATenantOfNullAndAnEmptyPayloadAreAnEnvelope(): void
    {
        $envelope = ['tenant' => null, 'data' => []] + $this->fixture();

        $read = (new ReadDomainEventEnvelope())($envelope);

        $this->assertNull($read->tenant());
        $this->assertSame([], $read->data());
    }

    public function testASixthKeyIsNotRead(): void
    {
        $read = (new ReadDomainEventEnvelope())($this->fixture() + ['trace' => 'x']);

        $this->assertSame('orderPlaced', $read->eventName());
    }

    /**
     * @return iterable<string, array{0: array<mixed>}>
     */
    public static function brokenEnvelopes(): iterable
    {
        $fixture = json_decode((string) file_get_contents(self::FIXTURE), true, 512, JSON_THROW_ON_ERROR);
        foreach (['event', 'eventId', 'occurredAt', 'tenant', 'data'] as $key) {
            $missing = $fixture;
            unset($missing[$key]);
            yield $key . ' missing' => [$missing];
        }
        yield 'event empty' => [['event' => ''] + $fixture];
        yield 'event a number' => [['event' => 7] + $fixture];
        yield 'eventId null' => [['eventId' => null] + $fixture];
        yield 'occurredAt without offset' => [['occurredAt' => '2026-01-15 10:30:00'] + $fixture];
        yield 'occurredAt an impossible day' => [['occurredAt' => '2026-02-30T10:30:00+00:00'] + $fixture];
        yield 'occurredAt with fraction' => [['occurredAt' => '2026-01-15T10:30:00.123+00:00'] + $fixture];
        yield 'tenant a number' => [['tenant' => 3] + $fixture];
        yield 'data a text' => [['data' => 'x'] + $fixture];
    }

    /**
     * @param array<mixed> $envelope
     */
    #[DataProvider('brokenEnvelopes')]
    public function testWhatIsNotAnEnvelopeIsRefused(array $envelope): void
    {
        $this->expectException(NoDomainEventEnvelopeException::class);

        (new ReadDomainEventEnvelope())($envelope);
    }

    /**
     * @return array<mixed>
     */
    private function fixture(): array
    {
        return json_decode((string) file_get_contents(self::FIXTURE), true, 512, JSON_THROW_ON_ERROR);
    }
}
