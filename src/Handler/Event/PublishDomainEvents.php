<?php

declare(strict_types=1);

namespace JardisSupport\Response\Handler\Event;

use DateTimeInterface;
use JardisSupport\Contract\Kernel\DomainEventInterface;
use JardisSupport\Contract\Kernel\DomainResponseInterface;
use JardisSupport\Contract\Kernel\EventScope;
use JardisSupport\Contract\Messaging\MessagingServiceInterface;
use JardisSupport\Response\Data\DomainEventEnvelope;
use LogicException;
use Psr\Log\LoggerInterface;

/**
 * Hands the domain events of a successful answer to a queue, one envelope per event.
 *
 * - Only a successful answer ({@see DomainResponseInterface::isSuccess()}) and only the events of
 *   {@see EventScope::Domain}; internal events stay in the system. A failed answer hands over nothing.
 * - Without a messaging service (`null`) nothing happens and nothing is thrown.
 * - Every event becomes the array envelope `{event, eventId, occurredAt, tenant, data}` of
 *   {@see DomainEventEnvelope} (`occurredAt` as ATOM text, `data` the payload of the event), handed to
 *   `MessagingServiceInterface::publish()` under the given topic, in the order of the answer. The topic is the
 *   caller's choice; the package knows no naming rule for it. The tenant is the one of the request.
 * - An event of the domain scope that does not implement {@see DomainEventInterface} is a programming error: a
 *   {@see LogicException} naming its class, raised before the first envelope leaves, never dropped in silence.
 * - The answer is already committed when this step runs. A transport that answers `false` or throws does not turn
 *   it into a failure: the miss goes to the optional PSR-3 logger (`error`, context `topic`, `event`, `eventId`,
 *   `exception` when thrown), the remaining events are still handed over, nothing is thrown on. A logger that fails
 *   is ignored as well.
 *
 * Atomic closure - one entry point.
 *
 * @phpstan-type Envelope array{
 *     event: string,
 *     eventId: string,
 *     occurredAt: string,
 *     tenant: ?string,
 *     data: array<string, mixed>
 * }
 */
final class PublishDomainEvents
{
    public function __construct(private readonly ?LoggerInterface $logger = null)
    {
    }

    /**
     * @throws LogicException when an event of the domain scope does not implement DomainEventInterface
     */
    public function __invoke(
        DomainResponseInterface $answer,
        ?MessagingServiceInterface $messaging,
        string $topic,
        ?string $tenant
    ): void {
        if ($messaging === null || !$answer->isSuccess()) {
            return;
        }

        foreach ($this->envelopes($answer, $tenant) as $envelope) {
            $this->hand($messaging, $topic, $envelope);
        }
    }

    /**
     * All envelopes first, so that a programming error stops the step before anything has left.
     *
     * @return list<Envelope>
     */
    private function envelopes(DomainResponseInterface $answer, ?string $tenant): array
    {
        $envelopes = [];
        foreach ($answer->getEvents(EventScope::Domain) as $events) {
            foreach ($events as $event) {
                if (!$event instanceof DomainEventInterface) {
                    throw new LogicException(sprintf(
                        'The domain event %s does not implement %s and cannot be handed to a queue.',
                        $event::class,
                        DomainEventInterface::class
                    ));
                }
                $envelopes[] = [
                    DomainEventEnvelope::KEY_EVENT => $event->eventName(),
                    DomainEventEnvelope::KEY_EVENT_ID => $event->eventId(),
                    DomainEventEnvelope::KEY_OCCURRED_AT => $event->occurredAt()->format(DateTimeInterface::ATOM),
                    DomainEventEnvelope::KEY_TENANT => $tenant,
                    DomainEventEnvelope::KEY_DATA => $event->payload(),
                ];
            }
        }

        return $envelopes;
    }

    /**
     * @param Envelope $envelope
     */
    private function hand(MessagingServiceInterface $messaging, string $topic, array $envelope): void
    {
        try {
            $handed = $messaging->publish($topic, $envelope);
        } catch (\Throwable $failure) {
            $this->miss($topic, $envelope, $failure);

            return;
        }
        if (!$handed) {
            $this->miss($topic, $envelope, null);
        }
    }

    /**
     * @param Envelope $envelope
     */
    private function miss(string $topic, array $envelope, ?\Throwable $failure): void
    {
        if ($this->logger === null) {
            return;
        }

        $context = ['topic' => $topic, 'event' => $envelope['event'], 'eventId' => $envelope['eventId']];
        if ($failure !== null) {
            $context['exception'] = $failure;
        }

        try {
            $this->logger->error('A domain event could not be handed to the queue.', $context);
        } catch (\Throwable) {
            // dropped on purpose - the answer does not depend on the log
        }
    }
}
