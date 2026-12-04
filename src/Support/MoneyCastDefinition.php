<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Casts\DecimalSerializedMoneyCast;
use JosefTraxler\LaravelMoney\Casts\MoneyCast;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;

/**
 * The currency of the money cast of a model attribute: the fixed currency or the currency column. The cast is resolved
 * from its definition as the model resolves it (e.g. Money::class . ':EUR,cents' by castUsing() of the money,
 * where the default currency is resolved too), so its arguments are not parsed again.
 *
 * @internal used by the integrations, e.g. the currency of MoneyInput of Filament
 */
final readonly class MoneyCastDefinition
{
    /**
     * @param non-empty-string|Contracts\Currencyable|null $currency the fixed currency, null for a currency column
     * @param non-empty-string|null $currencyColumn the column with the currency, null for a fixed currency
     *
     * @internal created by MoneyCast
     */
    public function __construct(
        public string|Contracts\Currencyable|null $currency,
        public ?string $currencyColumn,
    ) {
    }

    /**
     * The definition of the money cast of the attribute, null when the attribute has no money cast.
     *
     * @throws InvalidCastException when the definition of the money cast is invalid, as when the model reads
     *                              the attribute
     */
    public static function of(Model $model, string $attribute): ?self
    {
        $cast = $model->getCasts()[$attribute] ?? null;
        if (! is_string($cast)) {
            return null;
        }

        // the class and the arguments are split as by the model, e.g. "App\Money:EUR,cents"
        $segments = explode(':', $cast, limit: 2);
        $arguments = isset($segments[1]) ? explode(',', $segments[1]) : [];
        if (! is_a($segments[0], Castable::class, allow_string: true)) {
            return null;
        }

        $resolved = $segments[0]::castUsing($arguments);

        return $resolved instanceof MoneyCast || $resolved instanceof DecimalSerializedMoneyCast
            ? $resolved->definition()
            : null;
    }
}
