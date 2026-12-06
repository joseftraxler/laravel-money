<?php

declare(strict_types=1);

namespace Tests\Application\Filament\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use JosefTraxler\LaravelMoney\Money;

/**
 * A record with a money cast and children of the same model, edited in a repeater with a relationship.
 *
 * @property Money|null $price
 * @property int|null $parent_id
 */
final class Category extends Model
{
    protected $guarded = [];

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    protected function casts(): array
    {
        return [
            'price' => Money::class . ':EUR',
        ];
    }
}
