<?php

declare(strict_types=1);

namespace Tests\Application\Filament\Models;

use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Money;

/**
 * A record with money casts with a fixed currency, edited in ProductForm: an amount stored in decimal and in cents
 * (Money in the state of the form) and one serialized to the decimal (its decimal in the state).
 *
 * @property Money $price
 * @property Money $fee
 * @property Money $total
 */
final class Product extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'price' => Money::class . ':EUR',
            'fee' => Money::class . ':EUR,cents',
            'total' => Money::class . ':EUR,decimal,serialize',
        ];
    }
}
