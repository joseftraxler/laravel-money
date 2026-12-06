<?php

declare(strict_types=1);

namespace Tests\Stubs;

use JosefTraxler\LaravelMoney\Contracts\Allocator;

/**
 * An allocator that returns the given parts, even invalid ones, and records its calls.
 */
final class FakeAllocator implements Allocator
{
    /** @var list<array{string, list<string>}> */
    public array $calls = [];

    /**
     * @param array<mixed> $parts
     */
    public function __construct(private readonly array $parts)
    {
    }

    public function allocate(string $cents, array $ratios): array
    {
        $this->calls[] = [$cents, $ratios];
        /** @var non-empty-list<numeric-string> */
        return $this->parts;
    }
}
