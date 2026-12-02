<?php

declare(strict_types=1);

namespace Tests\Application\Livewire\Components;

use JosefTraxler\LaravelMoney\Money;
use Livewire\Component;

/**
 * Money as a property of a component, the property accepts a string for an invalid input of the user.
 */
final class PriceComponent extends Component
{
    public Money|string|null $price = null;

    public Money|string|null $saved = null;

    /**
     * The parameter is not typed as a class, which the container of Laravel 12 would try to resolve.
     */
    public function mount(mixed $price = null): void
    {
        $this->price = $price instanceof Money ? $price : Money::EUR('19.99');
    }

    public function save(): void
    {
        $validated = $this->validate(['price' => ['required', 'money:EUR,max:100']]);
        $this->saved = $validated['price'];
    }

    public function render(): string
    {
        return '<div></div>';
    }
}
