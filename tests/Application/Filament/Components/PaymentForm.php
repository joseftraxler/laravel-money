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

/**
 * A form with the currency chosen in another field and an amount compared with another field
 * (docs/integrations/filament.md, "Currency from another field" and "Comparing with another field").
 */
final class PaymentForm extends Component implements HasActions, HasSchemas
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
                    ->options(['EUR' => 'Euro', 'JPY' => 'Japanese yen', 'BHD' => 'Bahraini dinar'])
                    ->required(),
                TextInput::make('total')
                    ->required()
                    ->numeric()
                    ->rules(fn (Get $get): array => [MoneyAmount::currency($get('currency'))->gt(0)]),
                TextInput::make('paid')
                    ->numeric()
                    ->rules(fn (Get $get): array => [
                        MoneyAmount::currency($get('currency'))->gt(0)->lte(fn (): mixed => $get('total')),
                    ]),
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
