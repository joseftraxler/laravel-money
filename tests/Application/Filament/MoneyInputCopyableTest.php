<?php

declare(strict_types=1);

namespace Tests\Application\Filament;

use Illuminate\Support\Facades\App;
use JosefTraxler\LaravelMoney\Integrations\Filament\MoneyInput;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The button copying the amount of MoneyInput, see docs/integrations/filament.md, "The input and the state".
 */
final class MoneyInputCopyableTest extends MoneyInputTestCase
{
    #[DataProvider('dataCopiesTheAmountProvider')]
    public function testCopiesTheAmount(string $locale, float|string|null $state, string $copied): void
    {
        App::setLocale($locale);

        $html = self::form(static fn (): array => [MoneyInput::make('price')->currency('EUR')->default($state)->copyable()])->html();

        $this->assertStringContainsString("writeText({$copied})", html_entity_decode($html, ENT_QUOTES));
    }

    /**
     * @return iterable<string, array{string, float|string|null, string}>
     */
    public static function dataCopiesTheAmountProvider(): iterable
    {
        yield 'number' => ['en', 1234.56, "'1234.56'"];
        yield 'number in a locale with a decimal comma' => ['de', 1234.56, "'1234.56'"];
        yield 'localized input' => ['cs', '1 234,5', "'1234.50'"];
        yield 'not an amount' => ['en', 'abc', "'abc'"];
        yield 'empty' => ['en', null, "''"];
    }

    public function testShowsTheMessage(): void
    {
        $html = self::form(static fn (): array => [
            MoneyInput::make('price')->currency('EUR')->default(Money::EUR('1'))->copyable(copyMessage: 'Price copied', copyMessageDuration: 1500),
        ])->html();

        $this->assertStringContainsString(
            "\$tooltip('Price copied', { theme: \$store.theme, timeout: 1500 })",
            html_entity_decode($html, ENT_QUOTES),
        );
    }

    public function testIsNotCopyableByTheCondition(): void
    {
        $input = MoneyInput::make('price')->currency('EUR')->copyable(static fn (): bool => false);
        $html = self::form(static fn (): array => [$input])->html();

        $this->assertFalse($input->isCopyable());
        $this->assertStringNotContainsString('clipboard.writeText', $html);
    }
}
