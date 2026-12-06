<?php

declare(strict_types=1);

namespace Tests\Application\Filament\Components;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;
use Livewire\Component;
use Tests\Application\Filament\Models\Product;

/**
 * The form of a record with money casts with a fixed currency, filled and saved as by EditRecord of Filament.
 * The fields of money show its decimal and create the money when the form is saved, the decimal of the cast
 * serialized to the decimal is validated with numeric() (docs/integrations/filament.md, "Forms of models
 * with a money cast" and "Validation"), the rule money in both of its notations.
 */
final class ProductForm extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public Product $record;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill($this->record->attributesToArray());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('price')
                    ->required()
                    ->rules(['money:EUR,gt:0,max:10000'])
                    ->formatStateUsing(fn ($state) => $state instanceof Money ? $state->getDecimal() : $state)
                    ->dehydrateStateUsing(fn (int|float|string|null $state): ?Money => filled($state)
                        ? Money::fromDecimal($state, 'EUR')
                        : null),
                TextInput::make('fee')
                    ->required()
                    ->rules([MoneyAmount::currency('EUR')->gt(0)->max(10000)])
                    ->formatStateUsing(fn ($state) => $state instanceof Money ? $state->getDecimal() : $state)
                    ->dehydrateStateUsing(fn (int|float|string|null $state): ?Money => filled($state)
                        ? Money::fromDecimal($state, 'EUR')
                        : null),
                TextInput::make('total')
                    ->required()
                    ->numeric()
                    ->rules(['money:EUR,gt:0,max:10000']),
            ])
            ->statePath('data')
            ->model($this->record);
    }

    public function save(): void
    {
        $this->record->update($this->form->getState());
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}
