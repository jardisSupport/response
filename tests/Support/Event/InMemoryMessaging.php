<?php

declare(strict_types=1);

namespace JardisSupport\Response\Tests\Support\Event;

use JardisSupport\Contract\Messaging\Exception\PublishException;
use JardisSupport\Contract\Messaging\MessageConsumerInterface;
use JardisSupport\Contract\Messaging\MessageHandlerInterface;
use JardisSupport\Contract\Messaging\MessagePublisherInterface;
use JardisSupport\Contract\Messaging\MessagingServiceInterface;

/**
 * In-memory fake of the messaging port: keeps what was handed over, serialised the way the messaging
 * adapter does it (`json_encode` with `JSON_THROW_ON_ERROR`, no other flag); can answer `false` or throw.
 */
final class InMemoryMessaging implements MessagingServiceInterface
{
    public const OK = 'ok';
    public const REFUSE = 'refuse';
    public const THROW = 'throw';

    /** @var list<array{topic: string, message: string|object|array<mixed>, bytes: string}> */
    public array $published = [];

    public function __construct(private readonly string $mode = self::OK)
    {
    }

    public function publish(string $topic, string|object|array $message, array $options = []): bool
    {
        if ($this->mode === self::THROW) {
            throw new PublishException('queue down');
        }
        if ($this->mode === self::REFUSE) {
            return false;
        }
        $bytes = is_string($message) ? $message : json_encode($message, JSON_THROW_ON_ERROR);
        $this->published[] = ['topic' => $topic, 'message' => $message, 'bytes' => $bytes];

        return true;
    }

    public function consume(string $topic, MessageHandlerInterface $handler, array $options = []): void
    {
        throw new \LogicException('not used by the publishing step');
    }

    public function getPublisher(): MessagePublisherInterface
    {
        throw new \LogicException('not used by the publishing step');
    }

    public function getConsumer(): MessageConsumerInterface
    {
        throw new \LogicException('not used by the publishing step');
    }
}
