<?php

declare(strict_types=1);

namespace Tests\Application\Livewire\Components;

use JosefTraxler\LaravelMoney\Money;
use Livewire\Component;

/**
 * Money in an array property, as in the data of a Filament form filled from a model with a money cast.
 */
final class FormComponent extends Component
{
    /** @var array<string, mixed> */
    public array $data = [];

    /** @var array<string, mixed>|null */
    public ?array $saved = null;

    public function mount(): void
    {
        $this->data = ['price' => Money::EUR('19.99'), 'limit' => Money::EUR('100')];
    }

    public function save(): void
    {
        $this->validate([
            'data.price' => ['required', 'money:EUR,gt:0,lte:data.limit'],
            'data.limit' => ['required', 'money:EUR'],
        ]);
        $this->saved = $this->data;
    }

    public function render(): string
    {
        return '<div></div>';
    }
}
