<?php

namespace App\Livewire;

use App\Models\Product;
use App\Models\ProductGrade;
use App\Services\Catalog;
use App\Services\ProductCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class ProductWorkspace extends Component
{
    use WithFileUploads, WithPagination;

    #[Locked]
    public ?int $productId = null;

    #[Locked]
    public ?int $focusedGradeId = null;

    #[Locked]
    public array $original = [];

    public string $search = '';
    public string $date;
    public array $details = [];
    public array $grades = [];
    public $photo;
    public string $notice = '';
    public bool $warning = false;
    public bool $editing = false;

    public function mount(?int $productId = null, ?int $gradeId = null, string $search = ''): void
    {
        Gate::authorize('set-prices');
        $this->date = today()->toDateString();
        $this->search = $search;
        if ($gradeId) {
            $productId = ProductGrade::findOrFail($gradeId)->product_id;
            $this->focusedGradeId = $gradeId;
        }
        $product = $productId ? Product::findOrFail($productId) : $this->productsQuery()->first();
        $this->loadProduct($product);
        $this->editing = $productId !== null || $product === null;
    }

    public function updatedSearch(): void
    {
        $this->validate(['search' => 'string|max:100']);
        $this->resetPage('catalogPage');
    }

    public function selectProduct(int $id): void
    {
        Gate::authorize('set-prices');
        if ($id !== $this->productId) {
            if (! $this->canSwitch()) return;
            $this->focusedGradeId = null;
            $this->loadProduct(Product::findOrFail($id));
        }
        $this->editing = true;
        $this->dispatch('catalog-editor-opened', focusName: false);
    }

    public function newProduct(): void
    {
        Gate::authorize('manage');
        if (! $this->canSwitch()) return;
        $this->focusedGradeId = null;
        $this->loadProduct(null);
        $this->editing = true;
        $this->dispatch('catalog-editor-opened', focusName: true);
    }

    public function showList(): void
    {
        Gate::authorize('set-prices');
        $this->editing = false;
        $this->dispatch('catalog-list-opened');
    }

    public function cancelChanges(): void
    {
        Gate::authorize('set-prices');
        $this->loadProduct($this->productId ? Product::findOrFail($this->productId) : null);
    }

    public function updatedDate(): void
    {
        if (! $this->canSwitch()) {
            $this->date = $this->original['date'];
            return;
        }
        $this->validate(['date' => 'required|date_format:Y-m-d|before_or_equal:today']);
        $this->cancelChanges();
    }

    public function addGrade(): void
    {
        Gate::authorize('manage');
        abort_if(count($this->grades) >= 50, 422);
        $this->grades[] = ['id' => null, 'name' => '', 'active' => true, 'buy' => '', 'sell' => ''];
        $this->dispatch('catalog-grade-added', index: count($this->grades) - 1);
    }

    public function removeNewGrade(int $index): void
    {
        Gate::authorize('manage');
        abort_unless(isset($this->grades[$index]) && $this->grades[$index]['id'] === null, 422);
        unset($this->grades[$index]);
        $this->grades = array_values($this->grades);
    }

    public function save(): void
    {
        $product = app(ProductCatalog::class)->save(auth()->user(), $this->productId, [
            'date' => $this->date,
            'details' => $this->details, 'grades' => $this->grades,
        ], $this->original, $this->photo);
        $this->loadProduct($product);
        $this->notice = 'Tersimpan. Sayur, kualitas, dan harga sudah diperbarui.';
        $this->dispatch('daily-prices-updated', date: $this->date);
    }

    public function prepareCatalog(): void
    {
        Gate::authorize('manage');
        if (! $this->canSwitch()) return;
        app(Catalog::class)->prepare(auth()->user());
        $this->loadProduct($this->productId ? Product::findOrFail($this->productId) : $this->productsQuery()->first());
        $this->editing = true;
        $this->notice = 'Daftar sayur bawaan sudah dilengkapi.';
        $this->dispatch('catalog-editor-opened', focusName: false);
    }

    private function canSwitch(): bool
    {
        if ($this->details != ($this->original['details'] ?? []) || $this->grades != ($this->original['rows'] ?? []) || $this->photo) {
            $this->notice = 'Simpan atau batalkan perubahan sebelum memilih sayur atau tanggal lain.';
            $this->warning = true;
            $this->editing = true;
            $this->dispatch('catalog-editor-opened', focusName: false);
            return false;
        }
        return true;
    }

    private function loadProduct(?Product $product): void
    {
        $this->productId = $product?->id;
        $this->details = $product ? app(ProductCatalog::class)->details($product) : ['name' => '', 'aging_days' => 3, 'active' => true];
        $this->grades = [];
        $prices = [];
        if ($product) {
            $history = DB::table('price_histories')->whereIn('product_grade_id', $product->grades->pluck('id'))
                ->where('effective_date', '<=', $this->date)->whereNull('party_id')
                ->orderByDesc('effective_date')->orderByDesc('id')->get()->unique(fn ($row) => $row->product_grade_id.'-'.$row->side);
            foreach ($product->grades->sortBy('id') as $grade) {
                $sides = ['buy' => '', 'sell' => ''];
                foreach ($history->where('product_grade_id', $grade->id) as $price) $sides[$price->side] = bcadd((string) $price->price, '0', 2);
                $prices[$grade->id] = $sides;
                $this->grades[] = ['id' => $grade->id, 'name' => $grade->name, 'active' => (bool) $grade->active] + $sides;
            }
        } else {
            foreach (['A', 'B'] as $name) {
                $this->grades[] = ['id' => null, 'name' => $name, 'active' => true, 'buy' => '', 'sell' => ''];
            }
        }
        $this->original = ['details' => $this->details, 'rows' => $this->grades, 'prices' => $prices, 'date' => $this->date];
        $this->photo = null;
        $this->notice = '';
        $this->warning = false;
        $this->resetValidation();
    }

    private function productsQuery()
    {
        return Product::query()->when($this->search !== '', fn ($query) => $query->where(fn ($names) => $names
            ->where('name', 'like', '%'.$this->search.'%')->orWhereHas('grades', fn ($grades) => $grades->where('name', 'like', '%'.$this->search.'%'))))
            ->orderBy('name');
    }

    public function render()
    {
        Gate::authorize('set-prices');
        return view('livewire.product-workspace', [
            'products' => $this->productsQuery()->withCount('grades')->paginate(20, ['*'], 'catalogPage'),
            'selectedProduct' => $this->productId ? Product::find($this->productId) : null,
        ]);
    }
}
