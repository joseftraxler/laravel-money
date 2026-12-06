<?php

declare(strict_types=1);

namespace Tests\Application\Filament\Components;

use Closure;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Components\Component as SchemaComponent;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

/**
 * A form with fields of MoneyInput (docs/integrations/filament.md, "MoneyInput"), whose components and model are given
 * by the test before the form is created. A form of a record is filled from it as by EditRecord of Filament
 * and saves it, a form without a record is filled with the defaults and keeps the saved state.
 */
final class MoneyInputForm extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** @var (Closure(): array<SchemaComponent>)|null */
    public static ?Closure $components = null;

    /** @var Model|class-string<Model>|null a record, a model class (e.g. of a creating form) or no model */
    public static Model|string|null $model = null;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<string, mixed>|null */
    public ?array $saved = null;

    public function mount(): void
    {
        $this->form->fill(self::$model instanceof Model ? self::$model->attributesToArray() : null);
    }

    public function form(Schema $schema): Schema
    {
        $components = self::$components ?? throw new \LogicException('The test gives the components of the form.');

        return $schema
            ->components($components())
            ->statePath('data')
            ->model(self::$model);
    }

    public function save(): void
    {
        $this->saved = $this->form->getState();

        if (self::$model instanceof Model) {
            self::$model->update($this->saved);
            $this->form->saveRelationships();
        }
    }

    /**
     * Fills the form again for another record with the preserved state, as CreateRecord and CreateAction of Filament
     * do for "Create & create another": the state casts are applied to the preserved input, the hooks are not called.
     *
     * @param list<string> $preserved the preserved fields
     */
    public function createAnother(array $preserved): void
    {
        $preserveRawState = array_intersect_key($this->form->getRawState(), array_flip($preserved));

        $this->form->model(self::$model instanceof Model ? self::$model::class : self::$model);
        $this->form->fill();
        $this->form->rawState([...$this->form->getRawState(), ...$preserveRawState]);
        $hydratedDefaultState = null;
        $this->form->hydrateState($hydratedDefaultState, shouldCallHydrationHooks: false);
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}
