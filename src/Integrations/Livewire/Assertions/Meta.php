<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Integrations\Livewire\Assertions;

use JosefTraxler\LaravelMoney\Contracts\Money;
use JosefTraxler\LaravelMoney\Integrations\Livewire\Exceptions\InvalidStateException;
use JosefTraxler\LaravelMoney\Support\Iso4217;

/**
 * Assertions on the meta of money in a Livewire state, i.e. its class and currency, created by Meta::of().
 * Methods has… check the meta and return the assertion, value() returns the class and the currency as given
 * with the types narrowed by the checks.
 *
 * @template-covariant TClass
 * @template-covariant TCurrency
 *
 * @internal
 */
final class Meta
{
    /**
     * @param TClass $class
     * @param TCurrency $currency
     */
    private function __construct(
        private readonly mixed $class,
        private readonly mixed $currency,
    ) {
    }

    /**
     * @param array<array-key, mixed> $meta the meta of the state, a missing key is null
     * @return self<mixed, mixed>
     */
    public static function of(array $meta): self
    {
        return new self($meta['class'] ?? null, $meta['currency'] ?? null);
    }

    /**
     * A class implementing Money that is not abstract (nor an interface), so that only money is created
     * from the state sent back by the browser.
     *
     * @return self<TClass&class-string<Money>, TCurrency>
     *
     * @throws InvalidStateException when the class is not such a class
     */
    public function hasMoneyClass(): self
    {
        $class = $this->class;
        if (! is_string($class) || ! is_subclass_of($class, Money::class) || (new \ReflectionClass($class))->isAbstract()) {
            throw InvalidStateException::becauseClassIsNotMoney($class);
        }
        return new self($class, $this->currency);
    }

    /**
     * A three-letter uppercase code, as the synthesizer dehydrates it.
     *
     * @return self<TClass, TCurrency&non-empty-string>
     *
     * @throws InvalidStateException when the currency is not an ISO 4217 code
     */
    public function hasCurrencyCode(): self
    {
        $currency = $this->currency;
        if (! is_string($currency) || ! Iso4217::isCode($currency)) {
            throw InvalidStateException::becauseCurrencyIsNotIso4217($currency);
        }
        return new self($this->class, $currency);
    }

    /**
     * @return array{class: TClass, currency: TCurrency}
     */
    public function value(): array
    {
        return ['class' => $this->class, 'currency' => $this->currency];
    }
}
