<?php

declare(strict_types=1);

namespace Tests\Examples;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Casts\AsMoney;
use JosefTraxler\LaravelMoney\Money;

/**
 * A model stored in the database with the money casts aggregated by the macros of the Eloquent builder.
 *
 * @property Money $price
 * @property Money $fee
 * @property Money $total
 * @property Money $paid
 * @property Money $paid_in_cents
 * @property string $currency
 */
class TestExampleInvoiceModel extends Model
{
    public $timestamps = false;
    protected $table = 'invoices';
    protected $guarded = [];

    /**
     * @param Builder<self> $query
     */
    public function scopePaid(Builder $query): void
    {
        $query->whereNotNull('paid');
    }

    protected function casts(): array
    {
        return [
            'price' => Money::class . ':EUR',
            'fee' => AsMoney::inCents()->withCurrency('USD'),
            'total' => Money::class,
            'paid' => Money::class . ':currency',
            'paid_in_cents' => AsMoney::inCents()->withCurrencyColumn('currency'),
            'currency' => 'string',
            'note' => 'string',
        ];
    }
}
