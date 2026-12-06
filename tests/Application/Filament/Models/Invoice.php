<?php

declare(strict_types=1);

namespace Tests\Application\Filament\Models;

use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Money;

/**
 * A record with items of a repeater without a relationship stored in an attribute cast to an array, whose money
 * is stored as serialized by jsonSerialize(). The items have a field of the same name as the money cast
 * of the record, which is not their attribute.
 *
 * @property Money $price
 * @property array<array-key, mixed> $items
 */
final class Invoice extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'price' => Money::class . ':EUR',
            'items' => 'array',
        ];
    }
}
