<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Double;

use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

/**
 * A unary transport that records each request and answers from a script:
 * each entry is a response to return or a Throwable to throw; the last
 * entry repeats once the script runs out.
 */
final class RecordingTransport implements Transport
{
    /** @var list<ServiceRequest> */
    public private(set) array $requests = [];

    /** @var list<ServiceResponse|\Throwable> */
    private array $script;

    public function __construct(
        ServiceResponse|\Throwable ...$script,
    ) {
        $this->script = $script === [] ? [new ServiceResponse(statusCode: 200, body: 'ok')] : array_values($script);
    }

    public static function answering(int $status, mixed $body = null): self
    {
        return new self(new ServiceResponse(statusCode: $status, body: $body));
    }

    #[\Override]
    public function send(ServiceRequest $request): ServiceResponse
    {
        $this->requests[] = $request;
        $answer = count($this->script) > 1 ? array_shift($this->script) : $this->script[0];

        if ($answer instanceof \Throwable) {
            throw $answer;
        }

        return $answer;
    }

    #[\Override]
    public function supports(Protocol $protocol): bool
    {
        return true;
    }

    public function last(): ServiceRequest
    {
        return $this->requests[array_key_last($this->requests) ?? throw new \LogicException('no request was sent')];
    }
}
