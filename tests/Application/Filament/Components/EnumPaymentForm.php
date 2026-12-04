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
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;
use Livewire\Component;
use Tests\Examples\TestExampleCurrencyEnum;
use Tests\Examples\TestExampleStatusEnum;

/**
 * A form with the currency chosen from an enum, Currencyable given to the rule as it is and an enum without
 * Currencyable by its value (docs/integrations/filament.md, "Currency from another field").
 */
final class EnumPaymentForm extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<string, mixed>|null */
    public ?array $saved = null;

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('currency')
                    ->options(TestExampleCurrencyEnum::class)
                    ->required(),
                TextInput::make('price')
                    ->required()
                    ->numeric()
                    ->rules(fn (Get $get): array => [MoneyAmount::currency($get('currency'))]),
                Select::make('fee_currency')
                    ->options(TestExampleStatusEnum::class)
                    ->required(),
                TextInput::make('fee')
                    ->required()
                    ->numeric()
                    ->rules(fn (Get $get): array => [MoneyAmount::currency($get('fee_currency')?->value)]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $this->saved = $this->form->getState();
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}
