<?php

declare(strict_types=1);

namespace Tests\Application\Filament\Models;

use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Money;

/**
 * A record with a money cast with a currency column, edited in OrderForm.
 *
 * @property Money|null $price
 * @property string $currency
 */
final class Order extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'price' => Money::class . ':currency,cents',
            'currency' => 'string',
        ];
    }
}
