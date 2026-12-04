<?php

declare(strict_types=1);

namespace Tests\Application\Filament\Components;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;
use Livewire\Component;
use Tests\Application\Filament\Models\Order;

/**
 * The form of a record with a money cast with a currency column, the field shows the decimal of the money
 * and the money is created from it and the selected currency when the form is saved
 * (docs/integrations/filament.md, "Currency column").
 */
final class OrderForm extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public Order $record;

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
                Select::make('currency')
                    ->options(['EUR' => 'Euro', 'JPY' => 'Japanese yen', 'BHD' => 'Bahraini dinar'])
                    ->required(),
                TextInput::make('price')
                    ->rules(fn (Get $get): array => [MoneyAmount::currency($get('currency'))])
                    ->formatStateUsing(fn ($state) => $state instanceof Money ? $state->getDecimal() : $state)
                    ->dehydrateStateUsing(fn (int|float|string|null $state, Get $get): ?Money => filled($state)
                        ? Money::fromDecimal($state, $get('currency'))
                        : null),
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
