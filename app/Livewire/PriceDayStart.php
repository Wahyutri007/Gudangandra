<?php

namespace App\Livewire;

use App\Services\PriceDays;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class PriceDayStart extends Component
{
    #[Locked]
    public string $date = '';

    #[Locked]
    public bool $pending = false;

    #[Locked]
    public bool $needsPrices = false;

    public function mount(): void
    {
        $this->checkDay();
    }

    public function checkDay(): void
    {
        Gate::authorize('set-prices');
        $this->date = today()->toDateString();
        $this->needsPrices = app(PriceDays::class)->needsDecision($this->date);
        $this->pending = $this->needsPrices && ! session('price_day_deferred.'.$this->date, false);
    }

    public function choose(string $choice): void
    {
        Gate::authorize('set-prices');
        $this->date = today()->toDateString();
        app(PriceDays::class)->choose(auth()->user(), $choice);
        $this->checkDay();
        $this->dispatch('daily-prices-updated', date: $this->date);
        $this->dispatch('price-day-chosen', edit: $choice === 'change', date: $this->date);
    }

    public function defer(): void
    {
        session()->put('price_day_deferred.'.$this->date, true);
        $this->pending = false;
    }

    public function reopen(): void
    {
        session()->forget('price_day_deferred.'.today()->toDateString());
        $this->checkDay();
    }

    public function render()
    {
        return view('livewire.price-day-start');
    }
}
