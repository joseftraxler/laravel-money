<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * Allocator provides a facade for accessing the Allocator contract
 * within the LaravelMoney package.
 *
 * @method static non-empty-list<numeric-string> allocate(string $cents, non-empty-list<numeric-string> $ratios)
 *
 * @see \JosefTraxler\LaravelMoney\Contracts\Allocator
 */
class Allocator extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \JosefTraxler\LaravelMoney\Contracts\Allocator::class;
    }
}
