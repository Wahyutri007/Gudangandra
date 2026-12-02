<?php

namespace App\Livewire;

use App\Models\Document;
use App\Models\Product;
use App\Models\ProductGrade;
use App\Services\NoteReader;
use App\Services\Warehouse;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

class QuickEntry extends EasyEntry
{
    #[Locked]
    public bool $noteFilled = false;

    #[Locked]
    public ?int $lastSavedId = null;

    #[Locked]
    public string $lastSavedNumber = '';

    #[Locked]
    public string $lastSavedStatus = '';

    #[Locked]
    public array $historicalPurchasePrices = [];

    public function mount(string $type, ?int $documentId = null): void
    {
        abort_unless(in_array($type, ['purchase', 'sale'], true), 404);
        parent::mount($type, $documentId);
        $this->rememberPrices = false;
        foreach ($this->form['items'] as $index => &$item) {
            $item['price_mode'] ??= ! $documentId || trim((string) $item['price']) === '' ? 'daily' : 'custom';
            if ($type === 'purchase' && $documentId && $item['price_mode'] === 'custom') {
                $this->historicalPurchasePrices[$index] = ['grade' => $item['product_grade_id'], 'price' => $item['price']];
            }
            $item['weight_mode'] ??= 'net';
            $item['gross_quantity'] ??= '';
        }
        unset($item);
        $this->refreshDailyPrices();
    }

    public function chooseParty(int $id): void
    {
        if (($this->form['party_id'] ?? '') == $id) {
            return;
        }
        if (($this->form['party_id'] ?? '') != $id) {
            $this->form['deduction'] = '0';
        }
        foreach ($this->form['items'] as &$item) {
            $item['price_mode'] = 'daily';
        }
        unset($item);
        $this->historicalPurchasePrices = [];
        parent::chooseParty($id);
        $this->refreshDailyPrices();
    }

    public function selectProduct(int $id, bool $anotherGrade = false): void
    {
        $nextGrade = null;
        if ($this->type === 'purchase' && $anotherGrade) {
            $product = Product::where('active', true)->findOrFail($id);
            $nextGrade = $product->grades()->where('active', true)
                ->whereNotIn('id', array_column($this->form['items'], 'product_grade_id'))->orderBy('id')->first();
            if (! $nextGrade) {
                return;
            }
        }
        $before = count($this->form['items']);
        parent::selectProduct($id, $anotherGrade);
        if (count($this->form['items']) > $before) {
            if ($nextGrade) {
                $this->form['items'][$before]['product_grade_id'] = $nextGrade->id;
                $this->suggestHarvest($before);
            }
            $this->form['items'][$before]['price_mode'] = 'daily';
            $this->form['items'][$before]['weight_mode'] = 'net';
            $this->form['items'][$before]['gross_quantity'] = '';
        }
        $this->refreshDailyPrices();
    }

    public function removeItem(int $index): void
    {
        $prices = [];
        foreach (array_keys($this->form['items']) as $oldIndex) {
            if ($oldIndex !== $index) {
                $prices[] = $this->historicalPurchasePrices[$oldIndex] ?? null;
            }
        }
        parent::removeItem($index);
        $this->historicalPurchasePrices = array_filter($prices);
    }

    public function updatedForm($value, $key): void
    {
        $custom = [];
        if ($key === 'operational_date') {
            foreach ($this->form['items'] as $index => $item) {
                if (($item['price_mode'] ?? 'custom') === 'custom') {
                    $custom[$index] = $item['price'];
                }
            }
        }
        parent::updatedForm($value, $key);
        if ($this->type === 'purchase' && preg_match('/^items\.(\d+)\.weight_mode$/D', $key, $match)) {
            $index = (int) $match[1];
            $this->form['items'][$index]['gross_quantity'] = '';
            if ($value === 'gross') {
                $this->form['items'][$index]['quantity'] = '';
            }
            $this->resetValidation(['form.items.'.$index.'.quantity', 'form.items.'.$index.'.gross_quantity']);
        }
        foreach ($custom as $index => $price) {
            $this->form['items'][$index]['price'] = $price;
        }
        if (preg_match('/^items\.(\d+)\.price$/D', $key, $match)) {
            if ($this->type === 'sale') {
                $this->form['items'][(int) $match[1]]['price_mode'] = 'custom';
            } else {
                $this->refreshDailyPrices();
            }
        }
        if (preg_match('/^items\.(\d+)\.product_grade_id$/D', $key, $match)) {
            unset($this->historicalPurchasePrices[(int) $match[1]]);
            $this->form['items'][(int) $match[1]]['price_mode'] = 'daily';
        }
        if ($key === 'operational_date' || str_ends_with($key, '.product_grade_id')) {
            $this->refreshDailyPrices();
        }
    }

    public function useSpecialPrice(int $index): void
    {
        Gate::authorize('set-prices');
        abort_unless($this->type === 'sale', 403);
        abort_unless(isset($this->form['items'][$index]), 422);
        $this->form['items'][$index]['price_mode'] = 'custom';
    }

    #[On('note-import-approved')]
    public function applyNoteImport(array $data): void
    {
        abort_unless(config('note-reader.enabled'), 404);
        Gate::authorize('transact', $this->type);
        Gate::authorize('set-prices');
        $data = app(NoteReader::class)->validateImport($data, $this->type);
        $this->form['operational_date'] = $data['operational_date'] ?: $this->form['operational_date'];
        $this->chooseParty((int) $data['party_id']);
        $this->form['items'] = [];
        $this->historicalPurchasePrices = [];
        foreach ($data['items'] as $row) {
            $this->addItem();
            $index = count($this->form['items']) - 1;
            $this->form['items'][$index]['product_grade_id'] = (int) $row['product_grade_id'];
            $this->form['items'][$index]['quantity'] = $row['quantity'] ?? '';
            $this->form['items'][$index]['price'] = $row['price'] ?? '';
            $this->form['items'][$index]['price_mode'] = $this->type === 'sale' && ($row['price'] ?? '') !== '' && $row['price'] !== null ? 'custom' : 'daily';
            $this->form['items'][$index]['weight_mode'] = 'net';
            $this->form['items'][$index]['gross_quantity'] = '';
            $this->suggestHarvest($index);
        }
        $this->refreshDailyPrices();
        $this->resetValidation();
        $this->paymentChoice = 'later';
        $this->form['paid'] = '0';
        $this->form['deduction'] = '0';
        $this->noteFilled = true;
        $this->dispatch('note-form-filled');
    }

    public function useDailyPrice(int $index): void
    {
        abort_unless(isset($this->form['items'][$index]), 422);
        unset($this->historicalPurchasePrices[$index]);
        $this->form['items'][$index]['price_mode'] = 'daily';
        $this->refreshDailyPrices();
    }

    #[On('daily-prices-updated')]
    public function refreshDailyPrices(?string $date = null): void
    {
        if ($date !== null && $date > $this->form['operational_date']) {
            return;
        }
        foreach ($this->form['items'] as $index => &$item) {
            if ($this->type === 'purchase') {
                $historical = $this->historicalPurchasePrices[$index] ?? null;
                if ($historical && (int) $historical['grade'] === (int) $item['product_grade_id']) {
                    $item['price'] = $historical['price'];
                    $item['price_mode'] = 'custom';

                    continue;
                }
                $item['price_mode'] = 'daily';
            }
            if (($item['price_mode'] ?? 'custom') !== 'daily') {
                continue;
            }
            $price = app(Warehouse::class)->price((int) $item['product_grade_id'], $this->form['operational_date'], $this->type === 'purchase' ? 'buy' : 'sell');
            $item['price'] = $price === null ? '' : bcadd($price, '0', 2);
        }
        unset($item);
    }

    public function save(string $status): void
    {
        $this->validateReceivingWeights($status);
        DB::transaction(function () use ($status) {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            $this->refreshDailyPrices();
            $this->validatePurchasePrices($status);
            parent::save($status);
        });
    }

    private function validatePurchasePrices(string $status): void
    {
        if ($this->type !== 'purchase' || $status !== 'final') {
            return;
        }
        $errors = [];
        foreach ($this->form['items'] as $index => $item) {
            if (($item['price_mode'] ?? 'daily') === 'daily' && trim((string) $item['price']) === '') {
                $grade = ProductGrade::with('product')->find($item['product_grade_id']);
                $errors['form.items.'.$index.'.price'] = 'Harga beli '.($grade ? $grade->product->name.' grade '.$grade->name : 'sayur ini').' belum diatur untuk tanggal transaksi. Atur di Harga sayur atau minta pemilik / keuangan mengisinya.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function validateReceivingWeights(string $status): void
    {
        if ($this->type !== 'purchase') {
            return;
        }
        $this->validate(['form.items.*.weight_mode' => 'sometimes|required|in:net,gross']);
        foreach ($this->form['items'] as $index => $item) {
            if (($item['weight_mode'] ?? 'net') !== 'gross') {
                continue;
            }
            $gross = $this->receivingWeight($item['gross_quantity'] ?? '', 'form.items.'.$index.'.gross_quantity', 'berat kotor', $status === 'final');
            $net = $this->receivingWeight($item['quantity'], 'form.items.'.$index.'.quantity', 'berat bersih', $status === 'final');
            if ($gross !== null && $net !== null && bccomp($net, $gross, 3) > 0) {
                throw ValidationException::withMessages(['form.items.'.$index.'.quantity' => 'Berat bersih tidak boleh melebihi berat kotor.']);
            }
        }
    }

    private function receivingWeight(mixed $value, string $field, string $label, bool $required): ?string
    {
        if (! $required && ($value === '' || $value === null)) {
            return null;
        }
        try {
            if (! is_string($value) && ! is_numeric($value)) {
                throw ValidationException::withMessages([$field => 'Berat tidak valid.']);
            }
            $weight = Decimal::input($value, 3);
        } catch (ValidationException $error) {
            throw ValidationException::withMessages([$field => 'Isi '.$label.' dengan angka positif, maksimal 3 angka desimal. Contoh: 12,5.']);
        }
        if (bccomp($weight, '0', 3) <= 0) {
            throw ValidationException::withMessages([$field => ucfirst($label).' harus lebih dari nol.']);
        }

        return $weight;
    }

    protected function afterSaved(Document $document, string $status): void
    {
        $this->noteFilled = false;
        $party = $this->form['party_id'];
        $date = $this->form['operational_date'];
        $cash = $this->form['cash_account_id'];
        $this->lastSavedId = $document->id;
        $this->lastSavedNumber = $document->number;
        $this->lastSavedStatus = $status;
        $this->documentId = null;
        $this->historicalPurchasePrices = [];
        $this->paymentChoice = 'later';
        $this->productSearch = '';
        parent::mount($this->type);
        $this->form['operational_date'] = $date;
        $this->form['cash_account_id'] = $cash;
        $this->form['items'] = [];
        $this->form['weights'] = [];
        if ($party) {
            $this->chooseParty((int) $party);
        }
        $this->rememberPrices = false;
        $this->resetValidation();
        session()->forget('success');
        $this->dispatch('quick-entry-saved');
    }

    public function render()
    {
        $differences = [];
        foreach ($this->form['items'] as $index => $item) {
            if (($item['weight_mode'] ?? 'net') !== 'gross') {
                continue;
            }
            if (! is_scalar($item['gross_quantity'] ?? '')) {
                $differences[$index] = null;

                continue;
            }
            try {
                $gross = Decimal::input($item['gross_quantity'] ?? '', 3);
                $net = Decimal::input($item['quantity'], 3);
                $differences[$index] = bccomp($gross, '0', 3) > 0 && bccomp($net, '0', 3) > 0 ? bcsub($gross, $net, 3) : null;
            } catch (ValidationException $error) {
                $differences[$index] = null;
            }
        }

        $data = parent::render()->getData();
        $receivingGroups = collect($this->form['items'])->map(fn ($item, $index) => ['index' => $index, 'item' => $item])
            ->groupBy(fn ($row) => $data['grades']->get($row['item']['product_grade_id'])?->product_id ?? 'inactive-'.$row['index']);

        return view('livewire.quick-entry', $data + ['weightDifferences' => $differences, 'receivingGroups' => $receivingGroups]);
    }
}
