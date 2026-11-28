<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Unit\Double;

use KaririCode\ServiceClient\Contract\TokenSource;

/** A token source that numbers its tokens: token-1, then token-2 after a refresh. */
final class FakeTokenSource implements TokenSource
{
    /** @var list<string> */
    public private(set) array $audiences = [];

    private int $generation = 1;

    #[\Override]
    public function token(string $audience): string
    {
        $this->audiences[] = $audience;

        return 'token-' . $this->generation;
    }

    #[\Override]
    public function refresh(string $audience): string
    {
        $this->audiences[] = $audience;
        ++$this->generation;

        return 'token-' . $this->generation;
    }
}
