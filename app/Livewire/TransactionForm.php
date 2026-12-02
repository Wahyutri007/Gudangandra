<?php

namespace App\Livewire;

use App\Models\Document;
use App\Models\FarmerCrop;
use App\Models\InventoryLot;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductGrade;
use App\Services\FarmCosts;
use App\Services\FarmerCrops;
use App\Services\Warehouse;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

class TransactionForm extends Component
{
    #[Locked]
    public string $type;

    #[Locked]
    public ?int $documentId = null;

    public array $form = [];

    public string $partySearch = '';

    public function mount(string $type, ?int $documentId = null): void
    {
        Gate::authorize('transact', $type);
        abort_if($type === 'farm_close', 404);
        $this->type = $type;
        $this->documentId = $documentId;
        $this->form = ['operational_date' => today()->toDateString(), 'idempotency_key' => (string) Str::uuid(), 'status' => 'draft', 'party_id' => '', 'related_party_id' => '', 'cash_account_id' => DB::table('cash_accounts')->where('active', true)->value('id'), 'destination_cash_account_id' => '', 'crop_cycle_id' => '', 'category_id' => '', 'reference_id' => '', 'due_date' => '', 'notes' => '', 'amount' => '', 'paid' => '0', 'deduction' => '0', 'account_code' => 'CASH', 'direction' => 'out', 'inventory_lot_id' => '', 'items' => [], 'weights' => [], 'allocations' => []];
        if ($documentId) {
            $doc = Document::findOrFail($documentId);
            Gate::authorize('update', $doc);
            $this->form = array_replace($this->form, $doc->payload);
            $this->form['harvest_tracking'] = $doc->payload['harvest_tracking'] ?? 'number';
        } else {
            if (in_array($type, ['purchase', 'harvest'], true)) $this->form['harvest_tracking'] = 'date';
            $this->addItem();
            $this->addWeight();
            if ($type === 'loss') {
                $this->prefillStockItemFromRequest();
            }
        }
        $this->useWarehouseCash();
        $this->form['farm_id'] ??= ! empty($this->form['crop_cycle_id'])
            ? DB::table('crop_cycles')->where('id', $this->form['crop_cycle_id'])->value('farm_id') : '';
        if (in_array($type, ['harvest', 'farm_expense'], true) && ! array_key_exists('farm_period_id', $this->form)) {
            $this->form['farm_period_id'] = app(\App\Services\FarmPeriods::class)->current((int) $this->form['farm_id'])?->id;
        }
        if ($type === 'farm_expense' && ! empty($this->form['category_id'])) {
            $oldCategory = DB::table('categories')->find($this->form['category_id']);
            if ($oldCategory && $oldCategory->type !== 'farm_expense') {
                $this->form['category_id'] = DB::table('categories')->where('type', 'farm_expense')->where('name', $oldCategory->name)->where('active', true)->value('id') ?? '';
            }
        }
    }

    protected function useWarehouseCash(): void
    {
        if ($this->type !== 'transfer') {
            $this->form['cash_account_id'] = DB::table('cash_accounts')->where('kind', 'cash')->where('active', true)->orderBy('id')->value('id') ?? '';
        }
    }

    protected function prefillStockItemFromRequest(): void
    {
        if (! request()->filled('grade')) {
            return;
        }
        $data = request()->validate(['grade' => 'required|integer', 'quantity' => 'nullable|string|max:30']);
        $grade = ProductGrade::where('active', true)->whereHas('product', fn ($q) => $q->where('active', true))->findOrFail($data['grade']);
        $this->form['items'] = [];
        $this->addItem();
        $this->form['items'][0]['product_grade_id'] = $grade->id;
        $this->form['items'][0]['quantity'] = isset($data['quantity']) ? Decimal::input($data['quantity'], 3) : '';
        $this->refreshPrice(0);
    }

    public function addItem(): void
    {
        $grade = ProductGrade::where('active', true)->whereHas('product', fn ($q) => $q->where('active', true))
            ->when($this->type === 'harvest', fn ($q) => $q->whereIn('product_id', app(\App\Services\FarmPeriods::class)->productIds((int) ($this->form['farm_id'] ?? 0))))->first();
        $this->form['items'][] = ['product_grade_id' => $grade?->id ?? '', 'quantity' => '', 'price' => '0', 'disposition' => 'saleable', 'price_reason' => '', 'original_item_id' => '', 'farmer_crop_id' => '', 'harvest_number' => ''];
        $this->refreshPrice(count($this->form['items']) - 1);
        $this->suggestHarvest(count($this->form['items']) - 1);
    }

    protected function suggestHarvest(int $index): void
    {
        if (($this->form['harvest_tracking'] ?? '') === 'date' && isset($this->form['items'][$index])) {
            $this->form['items'][$index]['harvest_number'] = null;
            $this->form['items'][$index]['farmer_crop_id'] = '';
            return;
        }
        if ($this->type === 'harvest' && isset($this->form['items'][$index])) {
            $product = ProductGrade::find($this->form['items'][$index]['product_grade_id'] ?? null)?->product_id;
            $this->form['items'][$index]['harvest_number'] = $product ? app(FarmCosts::class)->nextHarvest((int) ($this->form['farm_id'] ?? 0), $product) : 1;
            return;
        }
        if ($this->type !== 'purchase' || ! isset($this->form['items'][$index])) {
            return;
        }
        $party = (int) ($this->form['party_id'] ?? 0);
        $product = ProductGrade::find($this->form['items'][$index]['product_grade_id'] ?? null)?->product_id;
        $service = app(FarmerCrops::class);
        $crop = $party && $product ? $service->current($party, $product) : null;
        $this->form['items'][$index]['farmer_crop_id'] = $crop?->id ?? '';
        $this->form['items'][$index]['harvest_number'] = $party && $product ? ($crop ? $service->nextHarvest($crop->id) : 1) : '';
    }

    public function removeItem(int $index): void
    {
        unset($this->form['items'][$index]);
        $this->form['items'] = array_values($this->form['items']);
    }

    public function addWeight(): void
    {
        $product = Product::where('active', true)->when($this->type === 'harvest', fn ($q) => $q->whereIn('id', app(\App\Services\FarmPeriods::class)->productIds((int) ($this->form['farm_id'] ?? 0))))->value('id');
        $this->form['weights'][] = ['product_id' => $product ?? '', 'gross' => '', 'tare' => '0'];
    }

    public function removeWeight(int $index): void
    {
        unset($this->form['weights'][$index]);
        $this->form['weights'] = array_values($this->form['weights']);
    }

    public function addAllocation(): void
    {
        $this->form['allocations'][] = ['invoice_id' => '', 'amount' => ''];
    }

    public function removeAllocation(int $index): void
    {
        unset($this->form['allocations'][$index]);
        $this->form['allocations'] = array_values($this->form['allocations']);
    }

    public function updatedForm($value, $key): void
    {
        if (in_array($this->type, ['harvest', 'farm_expense'], true) && $key === 'farm_id') {
            $this->form['farm_period_id'] = app(\App\Services\FarmPeriods::class)->current((int) $value)?->id;
        }
        if ($this->type === 'harvest' && $key === 'farm_id') {
            $this->form['items'] = [];
            $this->form['weights'] = [];
            $this->addItem();
            $this->addWeight();
            $this->resetValidation();
        }
        if ($this->type === 'harvest' && preg_match('/^items\.(\d+)\.product_grade_id$/D', $key, $match)) {
            $this->suggestHarvest((int) $match[1]);
        }
        if ($this->type === 'purchase') {
            if ($key === 'party_id') {
                foreach (array_keys($this->form['items']) as $index) {
                    $this->suggestHarvest($index);
                }
            }
            if (preg_match('/^items\.(\d+)\.product_grade_id$/D', $key, $match)) {
                $this->suggestHarvest((int) $match[1]);
            }
            if (preg_match('/^items\.(\d+)\.farmer_crop_id$/D', $key, $match)) {
                $index = (int) $match[1];
                $product = ProductGrade::find($this->form['items'][$index]['product_grade_id'] ?? null)?->product_id;
                $crop = FarmerCrop::where('party_id', $this->form['party_id'] ?: null)->where('product_id', $product)
                    ->whereIn('status', FarmerCrops::ACTIVE)->find((int) $value);
                $this->form['items'][$index]['harvest_number'] = ($this->form['harvest_tracking'] ?? '') === 'date'
                    ? null : ($crop ? app(FarmerCrops::class)->nextHarvest($crop->id) : '');
            }
        }
        if (preg_match('/^items\.(\d+)\.product_grade_id$/', $key, $m)) {
            $this->refreshPrice((int) $m[1]);
        }
        if (in_array($key, ['operational_date', 'party_id'])) {
            foreach (array_keys($this->form['items']) as $i) {
                $this->refreshPrice($i);
            }
        }
    }

    private function refreshPrice(int $index): void
    {
        if (! in_array($this->type, ['purchase', 'sale'])) {
            return;
        }
        $grade = (int) ($this->form['items'][$index]['product_grade_id'] ?? 0);
        $this->form['items'][$index]['price'] = app(Warehouse::class)->price($grade, $this->form['operational_date'], $this->type === 'purchase' ? 'buy' : 'sell') ?? '0';
    }

    public function save(string $status): void
    {
        $this->resetValidation();
        $this->useWarehouseCash();
        $this->form['status'] = $status;
        $payload = $this->form;
        if (in_array($this->type, ['purchase', 'sale'], true)) {
            $payload['due_date'] = null;
            $payload['collection_plan'] = null;
        }
        if (in_array($this->type, ['farm_expense', 'harvest'], true)) {
            $this->validate(['form.farm_id' => 'required|integer|exists:farms,id'], ['form.farm_id.required' => 'Pilih ladang terlebih dahulu.']);
            $payload['crop_cycle_id'] = null;
        }
        foreach (['party_id', 'related_party_id', 'cash_account_id', 'destination_cash_account_id', 'crop_cycle_id', 'farm_id', 'category_id', 'reference_id', 'inventory_lot_id', 'due_date'] as $key) {
            if (($payload[$key] ?? '') === '') {
                $payload[$key] = null;
            }
        }
        $doc = app(Warehouse::class)->submit(auth()->user(), $this->type, $payload, $this->documentId ? Document::findOrFail($this->documentId) : null);
        session()->flash('success', $status === 'final' ? 'Transaksi final tersimpan. Stok dan jurnal telah dicatat.' : 'Draft tersimpan; belum memengaruhi stok atau uang.');
        $this->redirectRoute('documents.show', ['document' => $doc->id], navigate: true);
    }

    public function render()
    {
        if ($this->type === 'farm_expense') {
            return view('livewire.farm-expense', [
                'farms' => DB::table('farms')->where('active', true)->orderBy('name')->get(),
                'categories' => DB::table('categories')->where('type', 'farm_expense')->where('active', true)->orderBy('id')->get()->reject(fn ($category) => FarmCosts::isWage($category->name)),
            ]);
        }
        $partyType = match ($this->type) {
            'purchase','advance','fertilizer','farmer_payment','farmer_repayment' => 'farmer','sale','customer_receipt' => 'customer','payroll','payroll_payment','employee_advance','employee_repayment' => 'employee','vendor_payment' => 'vendor',default => null
        };
        $invoices = Document::with('party')->where('status', 'final')->when($this->type === 'return', fn ($q) => $q->where('type', 'sale'))->when(! in_array($this->type, ['return', 'reversal']), fn ($q) => $q->where('party_id', $this->form['party_id'] ?: null))->latest('operational_date')->limit(300)->get();

        return view('livewire.transaction-form', [
            'parties' => Party::where('active', true)->when($partyType, fn ($q) => $q->where('type', $partyType))->when($this->partySearch, fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$this->partySearch.'%')->orWhere('id', $this->form['party_id'] ?: 0)))->orderBy('name')->get(),
            'vendors' => Party::where('active', true)->where('type', 'vendor')->get(),
            'grades' => ProductGrade::with('product')->where('active', true)->whereHas('product', fn ($q) => $q->where('active', true))
                ->when($this->type === 'harvest', fn ($q) => $q->whereIn('product_id', app(\App\Services\FarmPeriods::class)->productIds((int) ($this->form['farm_id'] ?? 0))))->get(),
            'products' => Product::where('active', true)->when($this->type === 'harvest', fn ($q) => $q->whereIn('id', app(\App\Services\FarmPeriods::class)->productIds((int) ($this->form['farm_id'] ?? 0))))->get(), 'cashAccounts' => DB::table('cash_accounts')->where('active', true)->get(),
            'farms' => DB::table('farms')->where('active', true)->orderBy('name')->get(),
            'categories' => DB::table('categories')->where('active', true)->where('type', $this->type === 'advance' ? 'advance' : 'expense')->get(), 'invoices' => $invoices,
            'returnItems' => Document::find($this->form['reference_id'] ?: 0)?->items()->with('grade.product')->get() ?? collect(),
            'lots' => InventoryLot::with('grade.product')->where('remaining_quantity', '>', 0)->orderBy('received_on')->get(),
        ]);
    }
}
