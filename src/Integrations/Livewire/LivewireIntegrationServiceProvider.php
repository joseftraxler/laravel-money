<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Integrations\Livewire;

use Illuminate\Support\ServiceProvider;
use Livewire\LivewireManager;

/**
 * Registers the synthesizer of money in Livewire. It is registered by the service provider of the package only
 * when Livewire is installed.
 *
 * @internal registered by LaravelMoneyServiceProvider
 */
class LivewireIntegrationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // the synthesizer is registered once Livewire is resolved, so that Livewire is not resolved without need
        $this->callAfterResolving(LivewireManager::class, static function (LivewireManager $livewire): void {
            $livewire->propertySynthesizer(MoneySynth::class);
        });
    }
}
