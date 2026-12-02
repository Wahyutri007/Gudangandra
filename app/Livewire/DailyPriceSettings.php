<?php

namespace App\Livewire;

use App\Models\ProductGrade;
use App\Services\DailyPrices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

class DailyPriceSettings extends Component
{
    #[Locked]
    public string $date;

    public array $prices = [];

    #[Locked]
    public array $originalPrices = [];

    public string $notice = '';

    #[Locked]
    public bool $standalone = false;

    public string $search = '';

    public string $selectedProduct = '';

    public string $selectedGrade = '';

    #[Locked]
    public ?string $side = null;

    #[Locked]
    public ?int $productId = null;

    public function mount(?string $date = null, bool $standalone = false): void
    {
        $this->standalone = $standalone;
        if ($standalone) {
            $this->search = (string) request()->query('q', '');
        }
        $this->loadDate($date ?? today()->toDateString());
        if ($standalone && $this->search === '') {
            $this->selectedProduct = (string) ($this->grades()->first()?->product_id ?? '');
        }
    }

    public function loadDate(string $date, ?string $side = null, ?int $productId = null): void
    {
        Gate::authorize('set-prices');
        validator(['date' => $date, 'side' => $side, 'product' => $productId], [
            'date' => 'required|date_format:Y-m-d|before_or_equal:today',
            'side' => 'nullable|in:buy,sell',
            'product' => ['nullable', 'integer', Rule::exists('products', 'id')->where('active', true)],
        ])->validate();
        $this->date = $date;
        $this->side = $this->standalone ? null : $side;
        $this->productId = $this->standalone ? null : $productId;
        if (! $this->standalone) {
            $this->selectedProduct = $productId === null ? '' : (string) $productId;
            $this->selectedGrade = '';
        }
        $this->search = $this->standalone ? $this->search : '';
        $this->notice = '';
        $this->prices = [];
        $history = DB::table('price_histories')->where('effective_date', '<=', $date)->whereNull('party_id')
            ->orderByDesc('effective_date')->orderByDesc('id')->get()->unique(fn ($row) => $row->product_grade_id.'-'.$row->side);
        foreach ($this->grades() as $grade) {
            $this->prices[$grade->id] = ['buy' => '', 'sell' => ''];
            foreach ($history->where('product_grade_id', $grade->id) as $row) {
                $this->prices[$grade->id][$row->side] = bcadd((string) $row->price, '0', 2);
            }
        }
        $this->originalPrices = $this->prices;
        $this->resetValidation();
    }

    public function save(): void
    {
        $prices = $this->productId === null ? $this->prices : array_intersect_key($this->prices, $this->originalPrices);
        if ($this->side !== null) {
            $prices = array_map(fn ($sides) => [$this->side => $sides[$this->side] ?? ''], $prices);
        }
        $saved = app(DailyPrices::class)->save(auth()->user(), $this->date, $prices, $this->originalPrices);
        $this->loadDate($this->date, $this->side, $this->productId);
        $this->notice = $saved ? 'Perubahan harga tersimpan dan berlaku sampai diubah lagi.' : 'Tidak ada perubahan harga. Harga terakhir tetap berlaku; harga kosong belum ditetapkan.';
        $this->dispatch('daily-prices-updated', date: $this->date);
        if (! $this->standalone) {
            $this->dispatch('daily-prices-saved');
        }
    }

    public function updatedSearch(): void
    {
        $this->validate(['search' => 'string|max:100']);
        $this->selectedProduct = $this->productId === null ? '' : (string) $this->productId;
        $this->selectedGrade = '';
    }

    public function updatedSelectedProduct(): void
    {
        $this->validate(['selectedProduct' => ['nullable', Rule::in($this->grades()->pluck('product_id')->unique()->all())]]);
        $this->selectedGrade = '';
        $this->resetValidation('selectedGrade');
    }

    public function updatedSelectedGrade(): void
    {
        $grades = $this->grades()->when($this->selectedProduct !== '', fn ($rows) => $rows->where('product_id', (int) $this->selectedProduct));
        $this->validate(['selectedGrade' => ['nullable', Rule::in($grades->pluck('id')->all())]], ['selectedGrade.in' => 'Pilih grade dari sayur yang sedang dipilih.']);
    }

    private function grades()
    {
        return ProductGrade::with('product')->where('active', true)->whereHas('product', fn ($query) => $query->where('active', true))
            ->when($this->productId !== null, fn ($query) => $query->where('product_id', $this->productId))
            ->get()->sortBy(fn ($grade) => $grade->product->name.' '.$grade->name);
    }

    public function render()
    {
        Gate::authorize('set-prices');
        $grades = $this->grades();
        $search = mb_strtolower(trim($this->search));

        return view('livewire.daily-price-settings', [
            'gradeCount' => $grades->count(),
            'priceProducts' => $grades->map->product->unique('id')->sortBy('name'),
            'selectableGrades' => $grades->when($this->selectedProduct !== '', fn ($rows) => $rows->where('product_id', (int) $this->selectedProduct)),
            'grades' => $grades->filter(fn ($grade) => ($this->selectedProduct === '' || $grade->product_id == $this->selectedProduct)
                && ($this->selectedGrade === '' || $grade->id == $this->selectedGrade)
                && ($search === '' || str_contains(mb_strtolower($grade->product->name.' '.$grade->name), $search))),
        ]);
    }
}
