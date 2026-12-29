<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Double;

use KaririCode\ServiceClient\Exception\ChannelClosedException;
use KaririCode\ServiceClient\Contract\Channel;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

/** An in-memory channel that echoes what it is sent. */
final class FakeChannel implements Channel
{
    /** @var list<mixed> */
    public private(set) array $sent = [];

    public private(set) bool $closed = false;

    #[\Override]
    public function send(mixed $payload): void
    {
        if ($this->closed) {
            throw ChannelClosedException::channelClosed('fake');
        }

        $this->sent[] = $payload;
    }

    #[\Override]
    public function receive(): ServiceResponse
    {
        if ($this->closed) {
            throw ChannelClosedException::channelClosed('fake');
        }

        return new ServiceResponse(statusCode: 200, body: array_shift($this->sent));
    }

    #[\Override]
    public function listen(): \Generator
    {
        while ($this->sent !== []) {
            yield $this->receive();
        }
    }

    #[\Override]
    public function close(): void
    {
        $this->closed = true;
    }

    #[\Override]
    public function isOpen(): bool
    {
        return !$this->closed;
    }
}
