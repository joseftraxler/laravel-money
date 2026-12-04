<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Integrations\Filament;

use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;
use JosefTraxler\LaravelMoney\Facades\MoneyDataProvider;
use JosefTraxler\LaravelMoney\Support\MoneyCastDefinition;

/**
 * The money cast of the model attribute of MoneyInput: the currency of the field and the money of the record.
 *
 * @internal used by MoneyInput
 */
final class MoneyInputModel
{
    /**
     * The currency of the money cast of the model attribute of the field, the default currency without a money cast:
     * a fixed currency, or the state of the field of the currency column when it is in the form, otherwise
     * the currency of the record.
     *
     * @throws InvalidCastException when the money cast is invalid
     */
    public static function currencyOf(MoneyInput $input): mixed
    {
        $model = self::modelOwner($input)?->getModelInstance();
        $definition = $model === null ? null : MoneyCastDefinition::of($model, $input->getName());

        if ($model === null || $definition === null) {
            return MoneyDataProvider::defaultCurrency();
        }
        if ($definition->currencyColumn === null) {
            return $definition->currency;
        }

        $column = $definition->currencyColumn;
        $field = $input->getRootContainer()->getComponentByStatePath(
            $input->resolveRelativeStatePath($column),
            withHidden: true,
            withAbsoluteStatePath: true,
        );

        return $field !== null ? $input->makeGetUtility()($column) : $model->getAttribute($column);
    }

    /**
     * Replaces the decimal of the money of the record serialized by its money cast (e.g. "1.500"
     * from attributesToArray() with the option serialize) by the money, so that it is not read as an input
     * in the locale (1500 in de). Only the state equal to the serialized decimal is replaced, the state of a form
     * without a record (e.g. the input preserved when another record is created) is not.
     *
     * @throws InvalidCastException when the money cast is invalid
     */
    public static function hydrateMoneyOfRecord(MoneyInput $input): void
    {
        $record = self::modelOwner($input)?->getRecord();
        $state = $input->getRawState();
        if (! $record instanceof Model || ! is_string($state) || MoneyCastDefinition::of($record, $input->getName()) === null) {
            return;
        }

        $money = $record->getAttribute($input->getName());
        if ($money instanceof Contracts\Money && $money->getDecimal() === $state) {
            $input->state($money);
        }
    }

    /**
     * The schema or the component whose model the field edits an attribute of: the closest one with its own model
     * (e.g. the form, an item of a repeater with a relationship). Null when there is none or the field is in a nested
     * state of that model (e.g. an item of a repeater without a relationship stored in an attribute cast to an array),
     * whose model and record Filament gives to the field too, but whose attributes are not the fields of the item.
     */
    private static function modelOwner(MoneyInput $input): Schema|Component|null
    {
        $node = $input->getContainer();
        while ($node !== null && ! self::hasOwnModel($node)) {
            if (filled($node->getStatePath(isAbsolute: false))) {
                return null;
            }
            $node = $node instanceof Schema ? $node->getParentComponent() : $node->getContainer();
        }

        return $node;
    }

    /**
     * Whether the schema or the component has its own record, or is the root schema or the schema of a relationship
     * (e.g. of an item of a repeater with a relationship), whose model may be only a class of a new record.
     */
    private static function hasOwnModel(Schema|Component $node): bool
    {
        if ($node instanceof Component) {
            return $node->getRecord(withContainerRecord: false) !== null;
        }

        $parent = $node->getParentComponent();

        return $parent === null
            || (method_exists($parent, 'getRelationship') && $parent->getRelationship() !== null)
            || $node->getRecord(withParentComponentRecord: false) !== null;
    }
}
