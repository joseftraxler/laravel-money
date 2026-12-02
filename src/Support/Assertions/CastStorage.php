<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;
use JosefTraxler\LaravelMoney\Support\Assert;

/**
 * Assertions on the storage of a money cast, i.e. the storage argument of its string notation or the storage
 * of a cast built by MoneyCastBuilder, created by Assert::thatCastStorage(). Methods is… check the storage and return
 * the assertion, value() returns the storage as given with the type narrowed by the checks.
 *
 * @template-covariant T of ?string
 *
 * @internal
 */
final class CastStorage
{
    /**
     * @param T $storage
     */
    public function __construct(
        private readonly ?string $storage,
    ) {
    }

    /**
     * @return self<'decimal'|'cents'>
     *
     * @throws InvalidCastException when the storage is neither "decimal" nor "cents"
     */
    public function isSupported(): self
    {
        $storage = $this->storage;
        if ($storage !== 'decimal' && $storage !== 'cents') {
            throw InvalidCastException::becauseStorageIsUnsupported((string) $storage);
        }
        return new self($storage);
    }

    /**
     * A storage is given, only a cast built by AsMoney has it, so only such a cast can be converted to the string
     * notation for casts() of a model.
     *
     * @return self<T&string>
     *
     * @throws InvalidCastException when the storage is null
     */
    public function isGiven(): self
    {
        $storage = $this->storage;
        if ($storage === null) {
            throw InvalidCastException::becauseCastHasNoStringNotation();
        }
        return new self($storage);
    }

    /**
     * @return T
     */
    public function value(): ?string
    {
        return $this->storage;
    }
}
