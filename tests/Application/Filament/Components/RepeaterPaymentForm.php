<?php

declare(strict_types=1);

namespace Tests\Application\Filament\Components;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;
use Livewire\Component;

/**
 * A repeater whose items have the currency chosen in another field of the same item
 * (docs/integrations/filament.md, "Currency from another field").
 */
final class RepeaterPaymentForm extends Component implements HasActions, HasSchemas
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
                Repeater::make('items')
                    ->schema([
                        Select::make('currency')
                            ->options(['EUR' => 'Euro', 'JPY' => 'Japanese yen', 'BHD' => 'Bahraini dinar'])
                            ->required(),
                        TextInput::make('price')
                            ->required()
                            ->numeric()
                            ->rules(fn (Get $get): array => [MoneyAmount::currency($get('currency'))->gt(0)]),
                    ])
                    ->defaultItems(0),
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
