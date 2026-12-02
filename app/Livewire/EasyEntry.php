<?php

namespace App\Livewire;

use App\Models\Document;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductGrade;
use App\Services\Collections;
use App\Services\Ledger;
use App\Services\Warehouse;
use App\Support\Decimal as D;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class EasyEntry extends TransactionForm
{
    public const TYPES = ['purchase', 'sale', 'customer_receipt', 'farmer_payment', 'expense', 'advance', 'farmer_repayment', 'payroll', 'payroll_payment', 'employee_advance', 'employee_repayment'];

    public string $productSearch = '';

    public string $paymentChoice = 'later';

    public bool $rememberPrices = true;

    public string $newPhone = '';

    public string $newCategory = '';

    #[Locked]
    public int $wizardStep = 1;

    #[Locked]
    public int $lastStep = 1;

    public function steps(): array
    {
        if (in_array($this->type, ['purchase', 'sale'])) {
            return [$this->type === 'purchase' ? 'Supplier / petani' : 'Pembeli / toke', 'Pilih sayur', 'Berat & harga', 'Pembayaran', 'Periksa & simpan'];
        }

        return $this->partyType() ? ['Pilih nama', 'Jumlah uang', 'Periksa & simpan'] : ['Rincian pengeluaran', 'Periksa & simpan'];
    }

    public function submitCurrentStep(): void
    {
        if ($this->wizardStep < count($this->steps())) {
            $this->nextStep();
        } else {
            $this->save('final');
        }
    }

    public function nextStep(): void
    {
        $this->validateStep($this->wizardStep);
        $this->moveTo(min($this->wizardStep + 1, count($this->steps())));
    }

    public function previousStep(): void
    {
        $this->resetValidation();
        $this->moveTo(max(1, $this->wizardStep - 1));
    }

    public function goToStep(int $step): void
    {
        abort_unless($step >= 1 && $step <= count($this->steps()), 422);
        if ($step > $this->wizardStep) {
            for ($index = 1; $index < $step; $index++) {
                try {
                    $this->validateStep($index);
                } catch (ValidationException $error) {
                    $this->moveTo($index);
                    throw $error;
                }
            }
        }
        $this->resetValidation();
        $this->moveTo($step);
    }

    private function moveTo(int $step): void
    {
        $this->wizardStep = $step;
        $this->lastStep = max($step, $this->lastStep);
        $this->dispatch('wizard-step-changed');
    }

    private function number(mixed $value, string $field, string $label, int $scale = 2, bool $positive = false): string
    {
        try {
            $number = D::input($value, $scale);
        } catch (ValidationException $error) {
            throw ValidationException::withMessages([$field => 'Isi '.$label.' dengan angka tanpa titik ribuan. Contoh: '.($scale === 3 ? '12,5 kg.' : '50000.').' Maksimal '.$scale.' angka desimal.']);
        }
        if ($positive && bccomp($number, '0', $scale) <= 0) {
            throw ValidationException::withMessages([$field => ucfirst($label).' harus lebih dari nol.']);
        }

        return $number;
    }

    private function validateStep(int $step): void
    {
        $isGoods = in_array($this->type, ['purchase', 'sale']);
        if ($step === 1) {
            $this->validate(['form.operational_date' => 'required|date_format:Y-m-d|before_or_equal:today'], [], ['form.operational_date' => 'tanggal transaksi']);
            if ($this->partyType()) {
                $this->validate([
                    'form.party_id' => ['required', Rule::exists('parties', 'id')->where('type', $this->partyType())->where('active', true)],
                ], ['form.party_id.required' => 'Pilih '.match ($this->partyType()) {
                    'farmer' => 'supplier / petani', 'employee' => 'karyawan', default => 'pembeli / toke'
                }.' terlebih dahulu.', 'form.party_id.exists' => 'Nama ini tidak aktif atau tidak sesuai. Pilih nama lain.']);
            }
        }
        if ($isGoods && $step === 2) {
            $this->validate(['form.items' => 'required|array|min:1|max:100', 'form.items.*.product_grade_id' => ['required', Rule::exists('product_grades', 'id')->where('active', true)]], ['form.items.required' => 'Pilih minimal satu sayur dari gambarnya.', 'form.items.min' => 'Pilih minimal satu sayur dari gambarnya.']);
        }
        if ($isGoods && $step === 3) {
            $this->validateStep(2);
            $requested = [];
            foreach ($this->form['items'] as $index => $item) {
                $grade = ProductGrade::with('product')->find($item['product_grade_id']);
                if (! $grade || ! $grade->active || ! $grade->product->active) {
                    throw ValidationException::withMessages(['form.items.'.$index.'.product_grade_id' => 'Sayur atau kualitasnya sudah nonaktif. Pilih sayur yang aktif.']);
                }
                $label = $grade->product->name;
                $quantity = $this->number($item['quantity'], "form.items.$index.quantity", 'berat '.$label, 3, true);
                $price = $this->number($item['price'], "form.items.$index.price", 'harga '.$label);
                if (! Gate::allows('set-prices')) {
                    $standard = app(Warehouse::class)->price($grade->id, $this->form['operational_date'], $this->type === 'purchase' ? 'buy' : 'sell');
                    if ($standard === null || bccomp($standard, $price, 2) !== 0) {
                        throw ValidationException::withMessages(["form.items.$index.price" => 'Harga '.$label.' belum sesuai harga hari ini. Minta pemilik atau keuangan mengatur harga.']);
                    }
                }
                D::total($quantity, $price);
                $requested[$grade->id] = bcadd($requested[$grade->id] ?? '0', $quantity, 3);
                if ($this->type === 'sale') {
                    $available = D::sum(DB::table('inventory_lots')->where('product_grade_id', $grade->id)->where('received_on', '<=', $this->form['operational_date'])->pluck('remaining_quantity'), 3);
                    if (bccomp($requested[$grade->id], $available, 3) > 0) {
                        throw ValidationException::withMessages(["form.items.$index.quantity" => 'Stok '.$label.' kualitas '.$grade->name.' hanya '.number_format((float) $available, 3, ',', '.').' kg. Kurangi berat atau catat sayur masuk terlebih dahulu.']);
                    }
                }
            }
            if ($this->type === 'purchase' && bccomp($this->total(true), '0', 2) <= 0) {
                throw ValidationException::withMessages(['form.items' => 'Nilai sayur masuk harus lebih dari nol. Periksa harga belinya.']);
            }
        }
        if ($isGoods && $step === 4) {
            $this->validate(['paymentChoice' => ['required', Rule::in(['now', 'part', 'later'])]]);
            $total = $this->total(true);
            $deduction = $this->type === 'purchase' ? $this->number($this->form['deduction'] ?: '0', 'form.deduction', 'potongan kasbon') : '0';
            if (bccomp($deduction, $total, 2) > 0 || ($this->type === 'purchase' && bccomp($deduction, app(Ledger::class)->balance('AR_FARMER', (int) $this->form['party_id'], through: $this->form['operational_date']), 2) > 0)) {
                throw ValidationException::withMessages(['form.deduction' => 'Potongan tidak boleh melebihi nilai sayur atau sisa kasbon petani.']);
            }
            $paid = match ($this->paymentChoice) {
                'now' => bcsub($total, $deduction, 2), 'part' => $this->number($this->form['paid'], 'form.paid', 'uang yang dibayar', 2, true), default => '0'
            };
            if (bccomp(bcadd($paid, $deduction, 2), $total, 2) > 0) {
                throw ValidationException::withMessages(['form.paid' => 'Uang dibayar dan potongan melebihi total nota. Periksa kembali jumlahnya.']);
            }
            if (bccomp($paid, '0', 2) > 0) {
                $this->validateCash($this->type === 'purchase' ? $paid : null);
            }
        }
        $amountStep = $this->partyType() ? 2 : 1;
        if (! $isGoods && $step === $amountStep) {
            $amount = $this->number($this->form['amount'], 'form.amount', $this->type === 'payroll' ? 'gaji' : 'jumlah uang', 2, $this->type !== 'customer_receipt');
            if ($this->type === 'payroll') {
                $this->validate([
                    'form.payroll_allocation' => 'required|in:warehouse,farm_warehouse,farm',
                    'form.farm_id' => ($this->form['payroll_allocation'] ?? 'warehouse') === 'warehouse'
                        ? 'nullable' : ['required', Rule::exists('farms', 'id')->where('active', true)],
                ], ['form.farm_id.required' => 'Pilih ladang tempat karyawan bekerja.', 'form.farm_id.exists' => 'Pilih ladang yang masih aktif.']);
                $this->validate(['paymentChoice' => ['required', Rule::in(['now', 'part', 'later'])]]);
                $deduction = $this->number($this->form['deduction'] ?: '0', 'form.deduction', 'potongan kasbon');
                $debt = app(Ledger::class)->balance('AR_EMPLOYEE', (int) $this->form['party_id'], through: $this->form['operational_date']);
                if (bccomp($deduction, '0', 2) < 0 || bccomp($deduction, $amount, 2) > 0 || bccomp($deduction, $debt, 2) > 0) {
                    throw ValidationException::withMessages(['form.deduction' => 'Potongan tidak boleh melebihi gaji atau sisa kasbon karyawan.']);
                }
                $paid = match ($this->paymentChoice) {
                    'now' => bcsub($amount, $deduction, 2),
                    'part' => $this->number($this->form['paid'], 'form.paid', 'gaji dibayar', 2, true),
                    default => '0.00',
                };
                if (bccomp(bcadd($paid, $deduction, 2), $amount, 2) > 0) {
                    throw ValidationException::withMessages(['form.paid' => 'Uang dibayar dan potongan melebihi gaji.']);
                }
                if (bccomp($paid, '0', 2) > 0) {
                    $this->validateCash($paid);
                }
            } else {
                $deduction = $this->type === 'customer_receipt' ? $this->number($this->form['deduction'] ?: '0', 'form.deduction', 'potongan toke') : '0.00';
                $settled = bcadd($amount, $deduction, 2);
                if (bccomp($settled, '0', 2) <= 0) {
                    throw ValidationException::withMessages(['form.amount' => 'Isi uang diterima atau potongan toke lebih dari nol.']);
                }
                if (bccomp($amount, '0', 2) > 0) {
                    $this->validateCash(in_array($this->type, ['farmer_payment', 'expense', 'advance', 'payroll_payment', 'employee_advance']) ? $amount : null);
                }
                if (in_array($this->type, ['customer_receipt', 'farmer_payment', 'farmer_repayment', 'payroll_payment', 'employee_repayment'])) {
                    $due = match ($this->type) {
                        'farmer_repayment' => app(Ledger::class)->balance('AR_FARMER', (int) $this->form['party_id'], through: $this->form['operational_date']),
                        'employee_repayment' => app(Ledger::class)->balance('AR_EMPLOYEE', (int) $this->form['party_id'], through: $this->form['operational_date']),
                        default => D::sum($this->unpaidInvoices()->map(fn ($invoice) => app(Collections::class)->due($invoice))),
                    };
                    if (bccomp($settled, $due, 2) > 0) {
                        throw ValidationException::withMessages(['form.amount' => 'Jumlah melebihi sisa yang belum dibayar (Rp '.number_format((float) $due, 0, ',', '.').').']);
                    }
                }
            }
            if ($this->type === 'expense') {
                $this->validate(['form.category_id' => ['required', Rule::exists('categories', 'id')->where('active', true)->where('type', 'expense')]], ['form.category_id.required' => 'Pilih keperluan pengeluaran.']);
            }
        }
    }

    private function validateCash(?string $outgoing = null): void
    {
        $this->useWarehouseCash();
        $missing = 'Aktifkan kas tunai gudang sebelum mencatat uang. Minta pemilik memeriksa pengaturan.';
        $this->validate(['form.cash_account_id' => ['required', Rule::exists('cash_accounts', 'id')->where('active', true)]], ['form.cash_account_id.required' => $missing]);
        if ($outgoing !== null) {
            $balance = app(Ledger::class)->balance('CASH', cash: (int) $this->form['cash_account_id'], through: $this->form['operational_date']);
            if (bccomp($outgoing, $balance, 2) > 0) {
                throw ValidationException::withMessages(['form.cash_account_id' => 'Uang gudang tidak cukup pada tanggal transaksi. Periksa saldo atau kurangi pembayaran.']);
            }
        }
    }

    public function mount(string $type, ?int $documentId = null): void
    {
        abort_unless(in_array($type, self::TYPES, true), 404);
        parent::mount($type, $documentId);
        if ($type === 'payroll') {
            $this->form['payroll_allocation'] ??= 'warehouse';
        }
        $this->useWarehouseCash();
        if ($documentId) {
            $this->paymentChoice = $this->form['payment_choice'] ?? 'later';
            if ($type === 'payroll' && ! isset($this->form['payment_choice'])) {
                try {
                    $paid = D::input($this->form['paid'] ?: '0');
                    $net = bcsub(D::input($this->form['amount'] ?: '0'), D::input($this->form['deduction'] ?: '0'), 2);
                    $this->paymentChoice = bccomp($paid, '0', 2) > 0 ? (bccomp($paid, $net, 2) >= 0 ? 'now' : 'part') : 'later';
                } catch (ValidationException $error) {
                }
            }
        } else {
            $this->form['items'] = [];
            $this->form['weights'] = [];
            if ($party = request()->integer('party')) {
                $this->chooseParty($party);
            }
            if (in_array($type, ['sale', 'purchase']) && ($product = request()->integer('product'))) {
                $this->selectProduct($product);
            }
            if ($type === 'sale') {
                $this->prefillStockItemFromRequest();
            }
        }
        $this->rememberPrices = $type === 'purchase' && Gate::allows('set-prices');
    }

    public function partyType(): ?string
    {
        return match ($this->type) {
            'sale', 'customer_receipt' => 'customer',
            'purchase', 'farmer_payment', 'advance', 'farmer_repayment' => 'farmer',
            'payroll', 'payroll_payment', 'employee_advance', 'employee_repayment' => 'employee',
            default => null,
        };
    }

    public function chooseParty(int $id): void
    {
        $party = Party::where('active', true)->where('type', $this->partyType())->findOrFail($id);
        if ($this->type === 'payroll' && ($this->form['party_id'] ?? '') != $party->id) {
            $this->form['deduction'] = '0';
        }
        $this->form['party_id'] = $party->id;
        $this->partySearch = '';
        parent::updatedForm($id, 'party_id');
        if (in_array($this->type, ['customer_receipt', 'farmer_payment', 'farmer_repayment', 'payroll_payment', 'employee_repayment'])) {
            $this->payFull();
        }
        $this->resetValidation('form.party_id');
        $this->dispatch('party-selected');
    }

    public function clearParty(): void
    {
        $this->form['party_id'] = '';
        $this->form['amount'] = '';
        $this->form['deduction'] = '0';
        parent::updatedForm('', 'party_id');
        $this->dispatch('party-cleared');
    }

    public function updatedForm($value, $key): void
    {
        parent::updatedForm($value, $key);
        if ($key === 'payroll_allocation' && $value === 'warehouse') {
            $this->form['farm_id'] = '';
            $this->form['crop_cycle_id'] = '';
        }
        if ($key === 'operational_date' && in_array($this->type, ['customer_receipt', 'farmer_payment', 'farmer_repayment', 'payroll_payment', 'employee_repayment'])) {
            $this->payFull();
        }
    }

    public function createParty(): void
    {
        Gate::authorize('manage');
        $this->partySearch = trim($this->partySearch);
        $this->validate(['partySearch' => 'required|string|max:150', 'newPhone' => 'nullable|string|max:30']);
        abort_unless($this->partyType(), 422);
        $party = DB::transaction(function () {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            $party = Party::where('type', $this->partyType())->whereRaw('LOWER(name) = ?', [mb_strtolower($this->partySearch)])->first();
            if ($party) {
                app(Warehouse::class)->require($party->active, 'Nama ini sudah ada tetapi nonaktif. Aktifkan melalui Daftar orang.');

                return $party;
            }
            $party = Party::create(['type' => $this->partyType(), 'name' => $this->partySearch, 'phone' => $this->newPhone ?: null, 'active' => true, 'collection_plan' => 'flexible']);
            app(Warehouse::class)->audit(auth()->id(), 'master.quick_add', 'parties', $party->id, null, $party->toArray(), 'Nama didaftarkan saat mencatat transaksi');

            return $party;
        });
        $this->newPhone = '';
        $this->chooseParty($party->id);
    }

    public function createCategory(): void
    {
        Gate::authorize('manage');
        abort_unless(in_array($this->type, ['expense', 'advance'], true), 422);
        $this->newCategory = trim($this->newCategory);
        $this->validate(['newCategory' => 'required|string|max:150']);
        $this->form['category_id'] = DB::transaction(function () {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            $type = $this->type === 'advance' ? 'advance' : 'expense';
            $category = DB::table('categories')->where('type', $type)->whereRaw('LOWER(name) = ?', [mb_strtolower($this->newCategory)])->first();
            if ($category) {
                app(Warehouse::class)->require((bool) $category->active, 'Keperluan ini sudah ada tetapi nonaktif. Aktifkan melalui Kategori.');

                return $category->id;
            }
            $data = ['type' => $type, 'name' => $this->newCategory, 'active' => true, 'created_at' => now(), 'updated_at' => now()];
            $id = DB::table('categories')->insertGetId($data);
            app(Warehouse::class)->audit(auth()->id(), 'master.quick_add', 'categories', $id, null, $data);

            return $id;
        });
        $this->newCategory = '';
    }

    public function selectProduct(int $id, bool $anotherGrade = false): void
    {
        $product = Product::where('active', true)->with(['grades' => fn ($q) => $q->where('active', true)])->findOrFail($id);
        if (! $anotherGrade && collect($this->form['items'])->contains(fn ($item) => $product->grades->contains('id', $item['product_grade_id']))) {
            return;
        }
        $grade = $product->grades->first();
        app(Warehouse::class)->require((bool) $grade, 'Sayur ini belum mempunyai kualitas yang aktif. Atur di Daftar sayur.');
        $this->form['items'][] = ['product_grade_id' => $grade->id, 'quantity' => '', 'price' => app(Warehouse::class)->price($grade->id, $this->form['operational_date'], $this->type === 'purchase' ? 'buy' : 'sell') ?? '', 'disposition' => 'saleable', 'price_reason' => 'Harga disepakati saat '.($this->type === 'sale' ? 'barang dikirim' : 'sayur diterima')];
        $last = count($this->form['items']) - 1;
        $this->form['items'][$last] += ['farmer_crop_id' => '', 'harvest_number' => ''];
        $this->suggestHarvest($last);
        $this->dispatch('product-selected', index: $last);
    }

    public function payFull(): void
    {
        if (! $this->form['party_id']) {
            return;
        }
        if (in_array($this->type, ['farmer_repayment', 'employee_repayment'])) {
            $this->form['amount'] = app(Ledger::class)->balance($this->type === 'employee_repayment' ? 'AR_EMPLOYEE' : 'AR_FARMER', (int) $this->form['party_id'], through: $this->form['operational_date']);

            return;
        }
        $collections = app(Collections::class);
        $this->form['amount'] = D::sum($this->unpaidInvoices()->map(fn ($invoice) => $collections->due($invoice)));
        if ($this->type === 'customer_receipt') {
            $deduction = $this->number($this->form['deduction'] ?: '0', 'form.deduction', 'potongan toke');
            $this->form['amount'] = bccomp($this->form['amount'], $deduction, 2) >= 0 ? bcsub($this->form['amount'], $deduction, 2) : '0.00';
        }
    }

    private function unpaidInvoices()
    {
        if (! $this->form['party_id']) {
            return collect();
        }
        $direction = match ($this->type) {
            'farmer_payment' => 'farmer', 'payroll', 'payroll_payment' => 'employee', default => 'customer'
        };

        return app(Collections::class)->invoices($direction, (int) $this->form['party_id'], $this->form['operational_date'])->get();
    }

    private function total(bool $strict = false): string
    {
        if (! in_array($this->type, ['purchase', 'sale'])) {
            try {
                return D::input($this->form['amount'] ?: '0');
            } catch (ValidationException $error) {
                if ($strict) {
                    throw $error;
                }

                return '0.00';
            }
        }
        $total = '0.00';
        foreach ($this->form['items'] as $item) {
            try {
                $total = bcadd($total, D::total(D::input($item['quantity'], 3), D::input($item['price'])), 2);
            } catch (ValidationException $error) {
                if ($strict) {
                    throw $error;
                }
            }
        }

        return $total;
    }

    public function save(string $status): void
    {
        $this->useWarehouseCash();
        if ($status === 'final') {
            for ($index = 1; $index < count($this->steps()); $index++) {
                try {
                    $this->validateStep($index);
                } catch (ValidationException $error) {
                    $this->moveTo($index);
                    throw $error;
                }
            }
        }
        $this->validate(['paymentChoice' => ['required', Rule::in(['now', 'part', 'later'])]]);
        $payload = $this->form;
        $payload['status'] = $status;
        $payload['entry_mode'] = 'simple';
        $payload['payment_choice'] = $this->paymentChoice;
        $payload['collection_plan'] = null;
        foreach (['party_id', 'related_party_id', 'cash_account_id', 'destination_cash_account_id', 'crop_cycle_id', 'category_id', 'reference_id', 'inventory_lot_id', 'due_date', 'farm_id'] as $key) {
            if (($payload[$key] ?? '') === '') {
                $payload[$key] = null;
            }
        }
        if (in_array($this->type, ['purchase', 'sale'])) {
            $payload['due_date'] = null;
            $payload['paid'] = match ($this->paymentChoice) {
                'now' => $this->total($status === 'final'), 'later' => '0', default => $payload['paid'],
            };
            if ($this->type === 'sale') {
                $payload['deduction'] = '0';
            }
            $payload['weighing_mode'] = 'net';
            $weights = [];
            foreach ($payload['items'] as &$item) {
                $item['price_reason'] = $item['price_reason'] ?: 'Harga disepakati saat transaksi';
                if ($this->type === 'purchase' && $status === 'final') {
                    $grade = ProductGrade::findOrFail($item['product_grade_id']);
                    $net = D::input($item['quantity'], 3);
                    $gross = ($item['weight_mode'] ?? 'net') === 'gross' ? D::input($item['gross_quantity'], 3) : $net;
                    $weight = $weights[$grade->product_id] ?? ['product_id' => $grade->product_id, 'gross' => '0.000', 'tare' => '0.000'];
                    $weight['gross'] = bcadd($weight['gross'], $gross, 3);
                    $weight['tare'] = bcadd($weight['tare'], bcsub($gross, $net, 3), 3);
                    $weights[$grade->product_id] = $weight;
                }
            }
            unset($item);
            $payload['weights'] = array_values($weights);
            if ($this->type === 'purchase' && collect($payload['items'])->contains('weight_mode', 'gross')) {
                $payload['weighing_mode'] = 'gross';
            }
            if ($this->type === 'purchase' && $this->paymentChoice === 'now' && $status === 'final') {
                $payload['paid'] = bcsub($payload['paid'], D::input($payload['deduction'] ?: '0'), 2);
                app(Warehouse::class)->require(bccomp($payload['paid'], '0', 2) >= 0, 'Potongan kasbon melebihi nilai sayur.');
            }
        }
        if ($this->type === 'payroll') {
            if ($payload['payroll_allocation'] === 'warehouse') {
                $payload['farm_id'] = null;
                $payload['crop_cycle_id'] = null;
            }
            $payload['paid'] = match ($this->paymentChoice) {
                'now' => bcsub($this->total($status === 'final'), $this->number($payload['deduction'] ?: '0', 'form.deduction', 'potongan kasbon'), 2),
                'later' => '0',
                default => $payload['paid'],
            };
        }
        $document = DB::transaction(function () use ($payload, $status) {
            $document = app(Warehouse::class)->submit(auth()->user(), $this->type, $payload, $this->documentId ? Document::findOrFail($this->documentId) : null);
            if ($status === 'final' && $this->rememberPrices && $this->type === 'purchase') {
                Gate::authorize('set-prices');
                foreach ($document->items as $item) {
                    $query = ['product_grade_id' => $item->product_grade_id, 'effective_date' => $payload['operational_date'], 'side' => 'buy', 'party_id' => null];
                    $existing = DB::table('price_histories')->where($query)->latest('id')->first();
                    if ($existing && bccomp($existing->price, $item->price, 2) === 0) {
                        continue;
                    }
                    $price = $query + ['price' => $item->price, 'reason' => $item->price_reason, 'user_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now()];
                    $id = DB::table('price_histories')->insertGetId($price);
                    app(Warehouse::class)->audit(auth()->id(), 'price.quick_save', 'price_histories', $id, null, $price, $item->price_reason);
                }
            }

            return $document;
        });
        session()->flash('success', $status === 'draft' ? 'Catatan sementara disimpan. Anda bisa melanjutkannya nanti.' : match ($this->type) {
            'sale' => 'Pengiriman tercatat. Sisa yang belum dibayar masuk ke daftar Jemput uang.',
            'purchase' => 'Sayur masuk sudah tercatat. Sisa hak petani tersimpan otomatis.',
            'customer_receipt' => 'Uang diterima. Tagihan nota terlama otomatis berkurang.',
            'farmer_payment' => 'Pembayaran petani sudah tercatat.',
            'payroll' => 'Gaji tercatat. Sisa yang belum diambil tersimpan untuk karyawan.',
            'payroll_payment' => 'Pengambilan gaji tercatat. Sisa gaji diperbarui.', default => 'Catatan berhasil disimpan.',
        });
        $this->afterSaved($document, $status);
    }

    protected function afterSaved(Document $document, string $status): void
    {
        $this->redirectRoute('documents.show', ['document' => $document->id], navigate: true);
    }

    public function render()
    {
        $isGoods = in_array($this->type, ['purchase', 'sale']);
        $products = $isGoods ? Product::where('active', true)->with(['grades' => fn ($q) => $q->where('active', true)])->orderBy('name')->get() : collect();
        $stocks = $isGoods ? DB::table('inventory_lots')->where('received_on', '<=', $this->form['operational_date'])->selectRaw('product_grade_id, SUM(remaining_quantity) as quantity')->groupBy('product_grade_id')->pluck('quantity', 'product_grade_id') : collect();
        $party = $this->form['party_id'] ? Party::find($this->form['party_id']) : null;
        $invoices = collect();
        if ($party && in_array($this->type, ['customer_receipt', 'farmer_payment', 'payroll', 'payroll_payment'])) {
            $invoices = $this->unpaidInvoices();
        }

        return view($isGoods ? 'livewire.easy-entry' : 'livewire.money-entry', [
            'products' => $products, 'visibleProducts' => $products->filter(fn ($product) => $this->productSearch === '' || str_contains(mb_strtolower($product->name), mb_strtolower($this->productSearch))),
            'grades' => $products->flatMap->grades->keyBy('id'), 'stocks' => $stocks, 'selectedParty' => $party,
            'parties' => Party::where('active', true)->where('type', $this->partyType())->when($this->partySearch !== '', fn ($q) => $q->where('name', 'like', '%'.$this->partySearch.'%'))->orderBy('name')->limit(8)->get(),
            'categories' => DB::table('categories')->where('active', true)->where('type', $this->type === 'advance' ? 'advance' : 'expense')->orderBy('name')->get(),
            'employeeDebt' => $party && $party->type === 'employee' ? app(Ledger::class)->balance('AR_EMPLOYEE', $party->id, through: $this->form['operational_date']) : '0.00',
            'payrollFarms' => $this->type === 'payroll' ? DB::table('farms')->where('active', true)->orderBy('name')->get() : collect(),
            'invoices' => $invoices, 'total' => $this->total(), 'collections' => app(Collections::class),
            'farmerDebt' => $party && $party->type === 'farmer' ? app(Ledger::class)->balance('AR_FARMER', $party->id, through: $this->form['operational_date']) : '0.00',
        ]);
    }
}
