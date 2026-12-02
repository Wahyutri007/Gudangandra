<?php

namespace App\Livewire;

use App\Models\ProductGrade;
use App\Services\StockCorrections;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class StockCorrection extends Component
{
    #[Locked]
    public bool $embedded = false;

    #[Locked]
    public string $expectedQuantity = '0.000';

    #[Locked]
    public ?string $recordedUnitCost = null;

    #[Locked]
    public string $idempotencyKey;

    public array $form = ['product_grade_id' => '', 'actual_quantity' => '', 'unit_cost' => '', 'notes' => ''];

    public function mount(bool $embedded = false): void
    {
        Gate::authorize('transact', 'adjustment');
        $this->embedded = $embedded;
        $this->selectGrade((int) request()->integer('grade'));
    }

    #[On('stock-count-requested')]
    public function selectGrade(int $grade = 0): void
    {
        Gate::authorize('transact', 'adjustment');
        $this->form['product_grade_id'] = $grade > 0 ? (string) $grade : '';
        $this->form['actual_quantity'] = '';
        $this->form['unit_cost'] = '';
        $this->form['notes'] = '';
        $this->idempotencyKey = (string) Str::uuid();
        $this->resetValidation();
        $this->loadSnapshot();
        if ($grade > 0) {
            $this->dispatch('stock-count-ready');
        }
    }

    public function updatedFormProductGradeId(): void
    {
        $this->selectGrade((int) $this->form['product_grade_id']);
    }

    private function loadSnapshot(): void
    {
        $snapshot = app(StockCorrections::class)->snapshot((int) $this->form['product_grade_id']);
        $this->expectedQuantity = $snapshot['quantity'];
        $this->recordedUnitCost = $snapshot['unit_cost'];
    }

    public function save(): void
    {
        Gate::authorize('transact', 'adjustment');
        $this->resetValidation();
        try {
            $document = app(StockCorrections::class)->save(auth()->user(), array_replace($this->form, [
                'expected_quantity' => $this->expectedQuantity, 'idempotency_key' => $this->idempotencyKey,
            ]));
        } catch (ValidationException $error) {
            if (isset($error->errors()['form.stock_snapshot'])) {
                $this->loadSnapshot();
            }
            throw $error;
        }
        session()->flash('success', $document ? 'Stok sudah disesuaikan. Catatan panen dan hak petani tetap.' : 'Stok sudah sesuai. Tidak ada perubahan yang perlu dicatat.');
        $this->redirectRoute('inventory', ['product_grade_id' => $this->form['product_grade_id']], navigate: true);
    }

    public function render()
    {
        Gate::authorize('transact', 'adjustment');
        $difference = preg_match('/^\d{1,11}(?:[.,]\d{1,3})?$/D', $this->form['actual_quantity'])
            ? bcsub(str_replace(',', '.', $this->form['actual_quantity']), $this->expectedQuantity, 3) : null;

        return view('livewire.stock-correction', [
            'difference' => $difference,
            'grades' => ProductGrade::with('product')->where('active', true)->whereHas('product', fn ($query) => $query->where('active', true))->get(),
        ]);
    }
}
