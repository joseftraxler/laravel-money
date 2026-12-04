<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Integrations\Filament;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Contracts\Validation\ValidatorAwareRule;
use Illuminate\Support\Facades\App;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;
use JosefTraxler\LaravelMoney\Support\Calculator;

/**
 * The rule of MoneyInput: MoneyAmount for the input read as Money::fromHumanReadable() reads it in the locale
 * of the application, so that the field is validated as the state cast reads it for the saving, with the messages
 * of MoneyAmount. Money and numbers are validated as they are, as the state cast reads them, and without a currency
 * the input cannot be read, the rule then fails as MoneyAmount does without a currency.
 *
 * @internal created by MoneyInput
 */
final readonly class LocalizedMoneyAmount implements DataAwareRule, ValidationRule, ValidatorAwareRule
{
    public function __construct(
        private MoneyAmount $rule,
        private ?Contracts\Currency $currency,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public function setData(array $data): static
    {
        $this->rule->setData($data);
        return $this;
    }

    public function setValidator(Validator $validator): static
    {
        $this->rule->setValidator($validator);
        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $this->rule->validate($attribute, $this->amountOf($value), $fail);
    }

    /**
     * The input as a decimal for MoneyAmount, null for an input that is not an amount in the locale.
     */
    private function amountOf(mixed $value): mixed
    {
        if (! is_string($value) || $this->currency === null) {
            return $value;
        }

        try {
            return app(Contracts\AmountParser::class)->parse($value, $this->currency, App::getLocale());
        } catch (InvalidNumberException) {
            return $this->decimalWithDigitsBeyondPrecision($value, $this->currency);
        }
    }

    /**
     * The decimal of an input with non-zero digits beyond the precision of the currency, which the parser rejects,
     * so that MoneyAmount reports the decimal places instead of not a number. The input is read again
     * with a precision above its length, whose decimal places the parser accepts (and does not read the decimal
     * separator as an ambiguous grouping one by them). Null for any other input that the parser rejects.
     *
     * @return numeric-string|null
     */
    private function decimalWithDigitsBeyondPrecision(string $input, Contracts\Currency $currency): ?string
    {
        try {
            $decimal = app(Contracts\AmountParser::class)
                ->parse($input, new CurrencyWithPrecision($currency, strlen($input)), App::getLocale());
        } catch (InvalidNumberException) {
            return null;
        }

        // MoneyAmount checks the notation of the decimal of a custom parser
        return Calculator::hasDigitsBeyond($decimal, $currency->getPrecision()) ? $decimal : null;
    }
}
