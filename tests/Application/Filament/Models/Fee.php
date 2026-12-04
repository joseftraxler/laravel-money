<?php

declare(strict_types=1);

namespace Tests\Application\Filament\Models;

use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Money;

/**
 * A record with a money cast serialized to the decimal in a currency with three decimal places, whose decimal
 * (e.g. "1.500") is a thousand times more in the format of a locale grouping by a dot (e.g. de).
 *
 * @property Money $amount
 */
final class Fee extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount' => Money::class . ':BHD,decimal,serialize',
        ];
    }
}
