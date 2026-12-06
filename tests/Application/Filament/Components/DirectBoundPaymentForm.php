<?php

declare(strict_types=1);

namespace Tests\Application\Filament\Components;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;
use Livewire\Component;

/**
 * A form with the state of another field given to the rule directly instead of by a callback, which
 * docs/integrations/filament.md warns against ("Comparing with another field"); the other field is not numeric(),
 * so its state is the input as it is.
 */
final class DirectBoundPaymentForm extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('total')
                    ->required()
                    ->rules([MoneyAmount::currency('EUR')->gt(0)]),
                TextInput::make('paid')
                    ->rules(fn (Get $get): array => [MoneyAmount::currency('EUR')->lte($get('total'))]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $this->form->getState();
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}
