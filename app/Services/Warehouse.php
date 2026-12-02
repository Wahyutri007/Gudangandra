<?php

namespace App\Services;

use App\Models\DailyClosing;
use App\Models\Document;
use App\Models\DocumentItem;
use App\Models\InventoryLot;
use App\Models\InventoryMovement;
use App\Models\Party;
use App\Models\ProductGrade;
use App\Models\User;
use App\Support\Decimal as D;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class Warehouse
{
    public function __construct(public Ledger $ledger) {}

    public function submit(User $user, string $type, array $input, ?Document $draft = null): Document
    {
        Gate::forUser($user)->authorize('transact', $type);
        $data = Validator::make($input, [
            'operational_date' => 'required|date_format:Y-m-d|before_or_equal:today',
            'idempotency_key' => 'required|uuid', 'status' => ['required', Rule::in(['draft', 'waiting', 'final'])],
            'party_id' => 'nullable|integer|exists:parties,id', 'related_party_id' => 'nullable|integer|exists:parties,id',
            'cash_account_id' => 'nullable|integer|exists:cash_accounts,id',
            'destination_cash_account_id' => 'nullable|integer|exists:cash_accounts,id',
            'crop_cycle_id' => 'nullable|integer|exists:crop_cycles,id', 'category_id' => 'nullable|integer|exists:categories,id',
            'farm_id' => 'nullable|integer|exists:farms,id',
            'farm_period_id' => 'nullable|integer|exists:farm_periods,id',
            'harvest_tracking' => 'nullable|in:date,number',
            'payroll_allocation' => 'nullable|in:warehouse,farm_warehouse,farm',
            'reference_id' => 'nullable|integer|exists:documents,id', 'due_date' => 'nullable|date_format:Y-m-d|after_or_equal:operational_date',
            'notes' => 'nullable|string|max:2000', 'amount' => 'nullable', 'paid' => 'nullable', 'deduction' => 'nullable',
            'items' => 'nullable|array|max:100', 'weights' => 'nullable|array|max:200', 'allocations' => 'nullable|array|max:100',
            'direction' => ['nullable', Rule::in(['in', 'out'])], 'account_code' => 'nullable|string|max:30',
            'inventory_lot_id' => 'nullable|integer|exists:inventory_lots,id',
            'collection_plan' => ['nullable', Rule::in(array_keys(Collections::PLANS))],
            'entry_mode' => 'nullable|in:simple', 'payment_choice' => 'nullable|in:now,part,later',
            'weighing_mode' => 'nullable|in:net,gross',
        ])->validate();
        if (in_array($type, ['purchase', 'sale'], true) && $data['status'] !== 'final') {
            Validator::make(['form' => $data], [
                'form.party_id' => ['required', 'integer', Rule::exists('parties', 'id')->where('type', $type === 'purchase' ? 'farmer' : 'customer')->where('active', true)],
                'form.items' => 'required|array|min:1',
                'form.items.*.product_grade_id' => ['required', 'integer', Rule::exists('product_grades', 'id')->where(fn ($query) => $query->where('active', true)->whereIn('product_id', DB::table('products')->where('active', true)->select('id')))],
            ], [
                'form.party_id.required' => 'Pilih '.($type === 'purchase' ? 'petani / supplier' : 'pembeli / toke').' sebelum menyimpan sementara.',
                'form.party_id.exists' => 'Pilih nama yang masih aktif dan sesuai.',
                'form.items.required' => 'Pilih minimal satu sayur sebelum menyimpan sementara.',
                'form.items.min' => 'Pilih minimal satu sayur sebelum menyimpan sementara.',
                'form.items.*.product_grade_id.required' => 'Pilih sayur dan grade sebelum menyimpan sementara.',
                'form.items.*.product_grade_id.exists' => 'Pilih sayur dan grade yang masih aktif.',
            ])->validate();
        }
        $hash = hash('sha256', json_encode([$type, $data], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($user, $type, $data, $hash, $draft) {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            $existing = Document::where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing && (! $draft || $existing->id !== $draft->id || in_array($existing->status, ['final', 'reversed'], true))) {
                $this->require($existing->request_hash === $hash, 'Permintaan ganda memiliki isi berbeda. Muat ulang formulir.');

                return $existing;
            }
            if ($draft) {
                $draft = Document::lockForUpdate()->findOrFail($draft->id);
                Gate::forUser($user)->authorize('update', $draft);
                $this->require(in_array($draft->status, ['draft', 'waiting'], true), 'Transaksi final tidak boleh diedit.');
                $this->require($draft->type === $type, 'Jenis transaksi tidak boleh berubah.');
            }
            $this->openDate($data['operational_date']);
            if ($data['status'] === 'final') {
                $latest = Document::whereNotNull('finalized_at')->max('operational_date');
                $this->require(! $latest || $data['operational_date'] >= $latest, 'Tanggal final harus berurutan. Gunakan tanggal terbuka terbaru untuk penyesuaian.');
            }
            if ($type === 'payroll') {
                $farmPay = in_array($data['payroll_allocation'] ?? 'warehouse', ['farm', 'farm_warehouse'], true);
                $data['crop_cycle_id'] = null;
                if (! $farmPay) {
                    $data['farm_id'] = null;
                } elseif ($data['status'] === 'final') {
                    Validator::make(['form' => $data], [
                        'form.farm_id' => ['required', Rule::exists('farms', 'id')->where('active', true)],
                    ], ['form.farm_id.required' => 'Pilih ladang tempat karyawan bekerja.', 'form.farm_id.exists' => 'Pilih ladang yang masih aktif.'])->validate();
                }
            }
            if ((in_array($type, ['farm_expense', 'harvest', 'farm_close'], true) || $type === 'payroll') && ! empty($data['farm_id'])) {
                if (in_array($type, ['farm_expense', 'harvest'], true) && array_key_exists('farm_period_id', $data)) {
                    $currentPeriod = app(FarmPeriods::class)->current((int) $data['farm_id']);
                    $this->require((int) $data['farm_period_id'] === (int) ($currentPeriod?->id), 'Periode ladang berubah sejak formulir dibuka. Muat ulang formulir dan periksa kembali panennya.');
                }
                $data['crop_cycle_id'] = app(FarmCosts::class)->cycleForFarm((int) $data['farm_id'], $data['operational_date']);
            }
            $fields = array_intersect_key($data, array_flip(['operational_date', 'due_date', 'party_id', 'related_party_id', 'cash_account_id', 'destination_cash_account_id', 'crop_cycle_id', 'category_id', 'reference_id', 'notes', 'idempotency_key', 'collection_plan']));
            $doc = $draft ?: new Document;
            $before = $draft?->toArray();
            $doc->fill($fields);
            $doc->fill(['type' => $type, 'status' => $data['status'], 'user_id' => $user->id, 'request_hash' => $hash, 'payload' => $data]);
            if (! $doc->exists) {
                $doc->number = strtoupper(substr($type, 0, 3)).'-'.Carbon::parse($data['operational_date'])->format('ymd').'-'.sprintf('%06d', (Document::max('id') ?? 0) + 1);
            }
            $doc->save();
            if ($data['status'] === 'final') {
                $this->finalize($doc, $data);
                $doc->update(['finalized_at' => now()]);
            }
            $this->audit($user->id, 'document.'.$data['status'], 'document', $doc->id, $before, $doc->fresh()->toArray(), $data['notes'] ?? null);

            return $doc->fresh();
        }, 3);
    }

    public function openDate(string $date): void
    {
        $period = DailyClosing::firstOrCreate(['operational_date' => $date]);
        $this->require($period->status === 'open', 'Tanggal ini sudah ditutup. Catat koreksi pada tanggal terbuka.');
    }

    private function party(Document $doc, string $type, bool $related = false): int
    {
        $id = $related ? $doc->related_party_id : $doc->party_id;
        $this->require((bool) Party::where('id', $id)->where('type', $type)->where('active', true)->exists(), 'Pilih '.(config('warehouse.party_types.'.$type)).' aktif yang sesuai.');

        return (int) $id;
    }

    private function cash(Document $doc): int
    {
        $this->require((bool) DB::table('cash_accounts')->where('id', $doc->cash_account_id)->where('active', true)->exists(), 'Catatan uang belum aktif. Minta pemilik memeriksa pengaturan.');

        return (int) $doc->cash_account_id;
    }

    private function amount(array $data, string $key = 'amount', bool $positive = true): string
    {
        $value = D::input($data[$key] ?? '0');
        if ($positive) {
            $this->require(bccomp($value, '0', 2) > 0, 'Nominal harus lebih dari nol.');
        }

        return $value;
    }

    private function finalize(Document $doc, array $data): void
    {
        $lines = [];
        $l = fn (...$args) => $this->ledger->line(...$args);
        $party = $doc->party_id;
        $cash = $doc->cash_account_id;
        $cycle = $doc->crop_cycle_id;
        switch ($doc->type) {
            case 'purchase':
            case 'harvest':
                if ($doc->type === 'purchase') {
                    $party = $this->party($doc, 'farmer');
                } else {
                    $this->cycle($cycle);
                }
                $items = $this->items($doc, $data);
                $this->weigh($doc, $data, $items);
                $total = D::sum($items->pluck('total'));
                $stock = '0.00';
                $loss = '0.00';
                foreach ($items as $item) {
                    if ($item->disposition === 'saleable') {
                        $this->receive($doc, $item);
                        $stock = bcadd($stock, $item->total, 2);
                    } else {
                        $loss = bcadd($loss, $item->total, 2);
                    }
                }
                $this->require(bccomp($total, '0', 2) > 0, 'Nilai pembelian/panen harus lebih dari nol.');
                $credit = $doc->type === 'purchase' ? 'AP_FARMER' : 'FARM_WIP';
                if ($doc->type === 'harvest' && empty($data['farm_id'])) {
                    $this->require(bccomp($this->ledger->balance('FARM_WIP', cycle: $cycle), $total, 2) >= 0, 'Biaya panen melebihi biaya produksi ladang yang belum ditransfer.');
                }
                $lines = [$l('INVENTORY', $stock), $l('LOSS', $loss), $l($credit, '0', $total, $doc->type === 'purchase' ? $party : null, null, $cycle)];
                if ($doc->type === 'harvest' && ! empty($data['farm_id'])) {
                    $lines = [$l('INVENTORY', $stock), $l('LOSS', $loss), ...app(FarmCosts::class)->harvestCredits((int) $data['farm_id'], $total, $data['operational_date'])];
                }
                $paid = $this->amount($data, 'paid', false);
                $deduct = $this->amount($data, 'deduction', false);
                if ($doc->type === 'harvest') {
                    $this->require(bccomp(bcadd($paid, $deduct, 2), '0', 2) === 0, 'Transfer internal tidak memiliki pembayaran/potongan petani.');
                }
                $this->require(bccomp(bcadd($paid, $deduct, 2), $total, 2) <= 0, 'Pembayaran dan potongan melebihi hak petani.');
                if ($doc->type === 'purchase') {
                    $this->require(bccomp($deduct, $this->ledger->balance('AR_FARMER', $party), 2) <= 0, 'Potongan melebihi utang petani.');
                }
                if (bccomp($deduct, '0', 2) > 0) {
                    $lines = array_merge($lines, [$l('AP_FARMER', $deduct, '0', $party), $l('AR_FARMER', '0', $deduct, $party)]);
                }
                if (bccomp($paid, '0', 2) > 0) {
                    $lines = array_merge($lines, [$l('AP_FARMER', $paid, '0', $party), $l('CASH', '0', $paid, null, $this->cash($doc))]);
                }
                $doc->fill(['total' => $total, 'paid' => $paid, 'deduction' => $deduct, 'cost' => $stock]);
                break;
            case 'sale':
                $party = $this->party($doc, 'customer');
                $items = $this->items($doc, $data);
                foreach ($items as $item) {
                    $this->require($item->disposition === 'saleable', 'Penjualan harus barang layak jual.');
                    $item->update(['cost' => $this->consume($doc, $item)]);
                }
                $total = D::sum($items->pluck('total'));
                $cost = D::sum($items->pluck('cost'));
                $paid = $this->amount($data, 'paid', false);
                $this->require(bccomp($paid, $total, 2) <= 0, 'Pembayaran melebihi nilai nota.');
                $lines = [$l('AR_CUSTOMER', $total, '0', $party), $l('REVENUE', '0', $total), $l('COGS', $cost), $l('INVENTORY', '0', $cost)];
                if (bccomp($paid, '0', 2) > 0) {
                    $lines = array_merge($lines, [$l('CASH', $paid, '0', null, $this->cash($doc)), $l('AR_CUSTOMER', '0', $paid, $party)]);
                }
                $doc->fill(['total' => $total, 'paid' => $paid, 'cost' => $cost]);
                break;
            case 'loss':
            case 'adjustment':
                $this->require(! empty($doc->notes), 'Alasan kerugian/opname wajib diisi.');
                $items = $this->items($doc, $data);
                $cost = '0';
                foreach ($items as $item) {
                    if ($doc->type === 'adjustment' && ($data['direction'] ?? 'out') === 'in') {
                        $this->receive($doc, $item);
                        $item->update(['cost' => $item->total]);
                    } else {
                        $item->update(['cost' => $this->consume($doc, $item)]);
                    }
                    $cost = bcadd($cost, $item->cost, 2);
                }
                $in = $doc->type === 'adjustment' && ($data['direction'] ?? 'out') === 'in';
                $lines = $in ? [$l('INVENTORY', $cost), $l('LOSS', '0', $cost)] : [$l('LOSS', $cost), $l('INVENTORY', '0', $cost)];
                $doc->fill(['total' => $cost, 'cost' => $cost]);
                break;
            case 'write_down':
                $this->require(! empty($doc->notes), 'Alasan penurunan nilai wajib diisi.');
                $lot = InventoryLot::lockForUpdate()->findOrFail($data['inventory_lot_id'] ?? 0);
                $amount = $this->amount($data);
                $this->require($lot->received_on->toDateString() <= $doc->operational_date->toDateString(), 'Batch belum diterima pada tanggal transaksi.');
                $this->require(bccomp($amount, $lot->remaining_cost, 2) <= 0 && bccomp($lot->remaining_quantity, '0', 3) > 0, 'Penurunan nilai melebihi nilai stok.');
                $lot->update(['remaining_cost' => bcsub($lot->remaining_cost, $amount, 2)]);
                InventoryMovement::create(['document_id' => $doc->id, 'inventory_lot_id' => $lot->id, 'quantity' => '0', 'cost' => '-'.$amount]);
                $lines = [$l('LOSS', $amount), $l('INVENTORY', '0', $amount)];
                $doc->total = $amount;
                $doc->cost = $amount;
                break;
            case 'return':
                [$lines,$total,$cost,$refund] = $this->salesReturn($doc, $data);
                $doc->fill(['total' => $total, 'cost' => $cost, 'paid' => $refund]);
                break;
            case 'advance': case 'employee_advance':
                $employee = $doc->type === 'employee_advance';
                $party = $this->party($doc, $employee ? 'employee' : 'farmer');
                $amount = $this->amount($data);
                $cash = $this->cash($doc);
                if ($doc->category_id) {
                    $this->require(DB::table('categories')->where('id', $doc->category_id)->where('type', 'advance')->where('active', true)->exists(), 'Pilih kategori kasbon aktif.');
                }
                $lines = [$l($employee ? 'AR_EMPLOYEE' : 'AR_FARMER', $amount, '0', $party), $l('CASH', '0', $amount, null, $cash)];
                $doc->total = $amount;
                break;
            case 'fertilizer':
                $party = $this->party($doc, 'farmer');
                $vendor = $this->party($doc, 'vendor', true);
                $amount = $this->amount($data);
                $lines = [$l('AR_FARMER', $amount, '0', $party), $l('AP_VENDOR', '0', $amount, $vendor)];
                $doc->total = $amount;
                break;
            case 'customer_receipt': case 'farmer_payment': case 'vendor_payment': case 'payroll_payment':
                $map = ['customer_receipt' => ['customer', 'AR_CUSTOMER', 'sale', true], 'farmer_payment' => ['farmer', 'AP_FARMER', 'purchase', false], 'vendor_payment' => ['vendor', 'AP_VENDOR', 'fertilizer', false], 'payroll_payment' => ['employee', 'AP_PAYROLL', 'payroll', false]];
                [$partyType,$code,$invoiceType,$incoming] = $map[$doc->type];
                $party = $this->party($doc, $partyType);
                $amount = $this->amount($data, positive: ! $incoming);
                $deduct = $incoming ? $this->amount($data, 'deduction', false) : '0.00';
                $settled = bcadd($amount, $deduct, 2);
                $this->require(bccomp($settled, '0', 2) > 0, 'Isi uang diterima atau potongan toke lebih dari nol.');
                $cash = bccomp($amount, '0', 2) > 0 ? $this->cash($doc) : null;
                $this->allocate($doc, $settled, $invoiceType, $data['allocations'] ?? []);
                $lines = $incoming ? [$l('CASH', $amount, '0', null, $cash), $l($code, '0', $settled, $party)] : [$l($code, $amount, '0', $party), $l('CASH', '0', $amount, null, $cash)];
                if (bccomp($deduct, '0', 2) > 0) {
                    $lines = array_merge($lines, $this->customerDiscountLines($doc, $deduct));
                }
                $doc->total = $amount;
                $doc->deduction = $deduct;
                break;
            case 'farmer_repayment': case 'employee_repayment':
                $employee = $doc->type === 'employee_repayment';
                $party = $this->party($doc, $employee ? 'employee' : 'farmer');
                $code = $employee ? 'AR_EMPLOYEE' : 'AR_FARMER';
                $amount = $this->amount($data);
                $this->require(bccomp($amount, $this->ledger->balance($code, $party), 2) <= 0, 'Pembayaran melebihi utang yang tersisa.');
                $lines = [$l('CASH', $amount, '0', null, $this->cash($doc)), $l($code, '0', $amount, $party)];
                $doc->total = $amount;
                break;
            case 'expense': case 'farm_expense':
                $amount = $this->amount($data);
                $cash = $this->cash($doc);
                $category = DB::table('categories')->where('id', $doc->category_id)->where('active', true)->first();
                $allowed = $doc->type === 'farm_expense' ? (empty($data['farm_id']) ? ['expense', 'farm_expense'] : ['farm_expense']) : ['expense'];
                $this->require($category && in_array($category->type, $allowed, true), 'Pilih kategori biaya aktif yang sesuai.');
                if ($doc->type === 'farm_expense') {
                    $this->require(! FarmCosts::isWage($category->name), 'Upah dicatat sekali melalui gaji karyawan, bukan sebagai biaya per ladang.');
                    $this->cycle($cycle);
                }
                $lines = [$l($doc->type === 'expense' ? 'OPEX' : 'FARM_WIP', $amount, '0', null, null, $cycle), $l('CASH', '0', $amount, null, $cash)];
                $doc->total = $amount;
                break;
            case 'payroll':
                $party = $this->party($doc, 'employee');
                $amount = $this->amount($data);
                $deduct = $this->amount($data, 'deduction', false);
                $paid = $this->amount($data, 'paid', false);
                $this->require(bccomp(bcadd($paid, $deduct, 2), $amount, 2) <= 0, 'Potongan dan pembayaran melebihi gaji.');
                $this->require(bccomp($deduct, $this->ledger->balance('AR_EMPLOYEE', $party), 2) <= 0, 'Potongan melebihi kasbon karyawan.');
                $farmBorne = ($data['payroll_allocation'] ?? 'warehouse') === 'farm';
                $lines = [$l($farmBorne ? 'FARM_WIP' : 'OPEX', $amount, '0', null, null, $farmBorne ? $cycle : null), $l('AP_PAYROLL', '0', $amount, $party)];
                if (bccomp($deduct, '0', 2) > 0) {
                    $lines = array_merge($lines, [$l('AP_PAYROLL', $deduct, '0', $party), $l('AR_EMPLOYEE', '0', $deduct, $party)]);
                }
                if (bccomp($paid, '0', 2) > 0) {
                    $lines = array_merge($lines, [$l('AP_PAYROLL', $paid, '0', $party), $l('CASH', '0', $paid, null, $this->cash($doc))]);
                }
                $doc->fill(['total' => $amount, 'paid' => $paid, 'deduction' => $deduct]);
                break;
            case 'transfer':
                $amount = $this->amount($data);
                $cash = $this->cash($doc);
                $to = $doc->destination_cash_account_id;
                $this->require($to && $to !== $cash && DB::table('cash_accounts')->where('id', $to)->where('active', true)->exists(), 'Pilih rekening tujuan aktif yang berbeda.');
                $lines = [$l('CASH', $amount, '0', null, $to), $l('CASH', '0', $amount, null, $cash)];
                $doc->total = $amount;
                break;
            case 'opening':
                $code = $data['account_code'] ?? '';
                $this->require(in_array($code, ['CASH', 'AR_CUSTOMER', 'AR_FARMER', 'AR_EMPLOYEE', 'AP_FARMER', 'AP_VENDOR', 'AP_PAYROLL', 'INVENTORY'], true), 'Pilih jenis saldo awal.');
                if ($code === 'INVENTORY') {
                    $items = $this->items($doc, $data);
                    foreach ($items as $item) {
                        $this->receive($doc, $item);
                    } $amount = D::sum($items->pluck('total'));
                } else {
                    $amount = $this->amount($data);
                }
                $partyMap = ['AR_CUSTOMER' => 'customer', 'AR_FARMER' => 'farmer', 'AR_EMPLOYEE' => 'employee', 'AP_FARMER' => 'farmer', 'AP_VENDOR' => 'vendor', 'AP_PAYROLL' => 'employee'];
                if (isset($partyMap[$code])) {
                    $party = $this->party($doc, $partyMap[$code]);
                } else {
                    $party = null;
                }
                if ($code === 'CASH') {
                    $cash = $this->cash($doc);
                } else {
                    $cash = null;
                }
                $liability = str_starts_with($code, 'AP_');
                $lines = $liability ? [$l('EQUITY', $amount), $l($code, '0', $amount, $party)] : [$l($code, $amount, '0', $party, $cash), $l('EQUITY', '0', $amount)];
                $doc->total = $amount;
                break;
            case 'farm_close':
                $period = app(FarmPeriods::class)->current((int) ($data['farm_id'] ?? 0));
                $this->require($period && $period->id === (int) ($data['farm_period_id'] ?? 0), 'Periode penutupan tidak sesuai dengan ladang aktif.');
                $amount = D::sum(app(FarmPeriods::class)->balances($period->id, $data['operational_date'])->pluck('balance'));
                $this->require(bccomp($amount, '0', 2) > 0, 'Tidak ada sisa biaya produksi yang perlu ditutup.');
                $lines = [$l('LOSS', $amount), ...app(FarmCosts::class)->harvestCredits((int) $data['farm_id'], $amount, $data['operational_date'])];
                $doc->total = $amount;
                break;
            case 'reversal':
                $lines = $this->reverse($doc);
                break;
            default: throw ValidationException::withMessages(['type' => 'Jenis transaksi tidak dikenal.']);
        }
        $doc->save();
        if ($doc->type !== 'reversal') {
            $lines = $this->gradeLines($doc, $lines);
        }
        $this->ledger->post($doc, $lines);
    }

    private function gradeLines(Document $doc, array $lines): array
    {
        $items = $doc->items()->get();
        $result = [];
        foreach ($lines as $line) {
            $code = $line['account_code'];
            $parts = [];
            if (in_array($code, ['INVENTORY', 'REVENUE', 'COGS', 'LOSS'], true)) {
                if ($doc->type === 'write_down') {
                    $parts[] = ['grade' => InventoryLot::findOrFail($doc->payload['inventory_lot_id'])->product_grade_id, 'amount' => $doc->total];
                } else {
                    foreach ($items as $item) {
                        $purchase = in_array($doc->type, ['purchase', 'harvest'], true);
                        if ($purchase && (($code === 'INVENTORY' && $item->disposition !== 'saleable') || ($code === 'LOSS' && $item->disposition === 'saleable'))) {
                            continue;
                        }
                        $amount = match ($code) {
                            'REVENUE' => $item->total,'COGS' => $item->cost,'LOSS' => $purchase ? $item->total : $item->cost,'INVENTORY' => ($purchase || $doc->type === 'opening') ? $item->total : $item->cost
                        };
                        $parts[] = ['grade' => $item->product_grade_id, 'amount' => $amount];
                    }
                }
            }
            if (! $parts) {
                $result[] = $line;

                continue;
            }
            $sum = D::sum(array_column($parts, 'amount'));
            $this->require(bccomp($sum, bcadd($line['debit'], $line['credit'], 2), 2) === 0, 'Alokasi nilai per grade tidak cocok dengan jurnal.');
            foreach ($parts as $part) {
                $copy = $line;
                $copy['product_grade_id'] = $part['grade'];
                $copy['debit'] = bccomp($line['debit'], '0', 2) > 0 ? $part['amount'] : '0';
                $copy['credit'] = bccomp($line['credit'], '0', 2) > 0 ? $part['amount'] : '0';
                $result[] = $copy;
            }
        }

        return $result;
    }

    private function customerDiscountLines(Document $payment, string $discount): array
    {
        $allocations = DB::table('payment_allocations')->where('payment_id', $payment->id)->orderBy('id')->get();
        $invoices = Document::with('items')->whereIn('id', $allocations->pluck('invoice_id'))->get()->keyBy('id');
        $returned = DocumentItem::whereIn('original_item_id', $invoices->flatMap->items->pluck('id'))
            ->whereHas('document', fn ($query) => $query->where('type', 'return')->where('status', 'final'))
            ->select('original_item_id')->selectRaw('SUM(total) as value')->groupBy('original_item_id')->pluck('value', 'original_item_id');
        $returnedQuantity = DB::table('inventory_movements as r')->join('documents as d', 'd.id', '=', 'r.document_id')
            ->where('d.type', 'return')->where('d.status', 'final')->select('r.reverses_movement_id')->selectRaw('SUM(r.quantity) as quantity')->groupBy('r.reverses_movement_id');
        $movements = DB::table('inventory_movements as m')->join('inventory_lots as lot', 'lot.id', '=', 'm.inventory_lot_id')
            ->join('document_items as source_item', 'source_item.id', '=', 'lot.document_item_id')->join('documents as source', 'source.id', '=', 'source_item.document_id')
            ->leftJoinSub($returnedQuantity, 'r', fn ($join) => $join->on('r.reverses_movement_id', '=', 'm.id'))
            ->whereIn('m.document_item_id', $invoices->flatMap->items->pluck('id'))->where('m.quantity', '<', 0)
            ->select('m.document_item_id', 'source.crop_cycle_id')->selectRaw('ROUND(-m.quantity - COALESCE(r.quantity,0),3) as quantity')->orderBy('m.id')->get()
            ->filter(fn ($movement) => bccomp((string) $movement->quantity, '0', 3) > 0)->groupBy('document_item_id');
        $shares = $this->prorate($discount, $allocations->pluck('amount')->all());
        $lines = [];
        foreach ($allocations as $index => $allocation) {
            $items = $invoices[$allocation->invoice_id]->items->filter(fn ($item) => bccomp(bcsub($item->total, (string) ($returned[$item->id] ?? '0'), 2), '0', 2) > 0)->values();
            if ($items->isEmpty()) {
                $lines[] = $this->ledger->line('REVENUE', $shares[$index]);
                continue;
            }
            $parts = $this->prorate($shares[$index], $items->map(fn ($item) => bcsub($item->total, (string) ($returned[$item->id] ?? '0'), 2))->all());
            foreach ($items as $key => $item) {
                $sources = $movements->get($item->id, collect())->values();
                if ($sources->isEmpty()) {
                    $lines[] = $this->ledger->line('REVENUE', $parts[$key]) + ['product_grade_id' => $item->product_grade_id];
                    continue;
                }
                $sourceParts = $this->prorate($parts[$key], $sources->pluck('quantity')->map(fn ($quantity) => (string) $quantity)->all(), 3);
                foreach ($sources as $sourceKey => $source) {
                    $lines[] = $this->ledger->line('REVENUE', $sourceParts[$sourceKey], cycle: $source->crop_cycle_id) + ['product_grade_id' => $item->product_grade_id];
                }
            }
        }

        return $lines;
    }

    private function prorate(string $amount, array $weights, int $scale = 2): array
    {
        $remaining = D::sum($weights, $scale);
        $parts = [];
        foreach ($weights as $weight) {
            $share = bccomp($remaining, $weight, $scale) === 0 ? $amount : D::round(bcdiv(bcmul($amount, $weight, 8), $remaining, 8));
            $parts[] = $share;
            $amount = bcsub($amount, $share, 2);
            $remaining = bcsub($remaining, $weight, $scale);
        }

        return $parts;
    }

    private function items(Document $doc, array $data)
    {
        $rows = Validator::make($data, ['items' => 'required|array|min:1|max:100', 'items.*.product_grade_id' => 'required|integer|exists:product_grades,id', 'items.*.quantity' => 'required', 'items.*.price' => 'required', 'items.*.disposition' => ['nullable', Rule::in(['saleable', 'reject', 'shrink'])], 'items.*.price_reason' => 'nullable|string|max:500'])->validate()['items'];
        $items = new Collection;
        foreach ($rows as $index => $row) {
            $grade = ProductGrade::with('product')->findOrFail($row['product_grade_id']);
            $this->require($grade->active && $grade->product->active, 'Sayur/grade tidak aktif.');
            $qty = D::input($row['quantity'], 3);
            $price = D::input($row['price']);
            $this->require(bccomp($qty, '0', 3) > 0, 'Berat harus lebih dari nol.');
            $disposition = $row['disposition'] ?? 'saleable';
            if ($disposition === 'shrink') {
                $this->require(bccomp($price, '0', 2) === 0, 'Susut tidak memiliki nilai beli. Catat barang berbayar sebagai reject.');
            }
            if (in_array($doc->type, ['purchase', 'sale'])) {
                $standard = $this->price($grade->id, $doc->operational_date->toDateString(), $doc->type === 'purchase' ? 'buy' : 'sell');
                if ($disposition === 'saleable' && ($standard === null || bccomp($standard, $price, 2) !== 0)) {
                    Gate::forUser(User::findOrFail($doc->user_id))->authorize('set-prices');
                    $this->require(! empty($row['price_reason']), 'Isi alasan harga khusus atau harga pertama yang belum mempunyai standar.');
                }
            }
            $harvest = app(FarmerCrops::class)->validateItem($doc, $grade, $data['items'][$index], $index);
            $items->push(DocumentItem::create(['document_id' => $doc->id, 'product_grade_id' => $grade->id, 'quantity' => $qty, 'price' => $price, 'total' => D::total($qty, $price), 'cost' => '0', 'disposition' => $disposition, 'price_reason' => $row['price_reason'] ?? null] + $harvest));
        }

        return $items;
    }

    public function price(int $grade, string $date, string $side): ?string
    {
        $q = DB::table('price_histories')->where('product_grade_id', $grade)->where('effective_date', '<=', $date)->where('side', $side);

        return $q->whereNull('party_id')->orderByDesc('effective_date')->orderByDesc('id')->value('price');
    }

    private function weigh(Document $doc, array $data, $items): void
    {
        $rows = Validator::make($data, ['weights' => 'required|array|min:1|max:200', 'weights.*.product_id' => 'required|integer|exists:products,id', 'weights.*.gross' => 'required', 'weights.*.tare' => 'required'])->validate()['weights'];
        $net = [];
        foreach ($rows as $row) {
            $gross = D::input($row['gross'], 3);
            $tare = D::input($row['tare'], 3);
            $this->require(bccomp($gross, $tare, 3) > 0, 'Berat kotor harus lebih besar dari tara.');
            $value = bcsub($gross, $tare, 3);
            $product = (int) $row['product_id'];
            $net[$product] = bcadd($net[$product] ?? '0', $value, 3);
            $doc->weighings()->create(['product_id' => $product, 'gross' => $gross, 'tare' => $tare, 'net' => $value]);
        }
        $sorted = [];
        foreach ($items->load('grade') as $item) {
            $id = $item->grade->product_id;
            $sorted[$id] = bcadd($sorted[$id] ?? '0', $item->quantity, 3);
        }
        $this->require(count($net) === count($sorted), 'Produk timbang dan hasil sortir harus sama.');
        foreach ($net as $id => $value) {
            $this->require(bccomp($value, $sorted[$id] ?? '0', 3) === 0, 'Hasil grade + reject + susut wajib sama dengan netto timbang per sayur.');
        }
    }

    private function receive(Document $doc, DocumentItem $item): void
    {
        $item->update(['cost' => $item->total]);
        $lot = InventoryLot::create(['document_item_id' => $item->id, 'product_grade_id' => $item->product_grade_id, 'received_on' => $doc->operational_date->toDateString(), 'quantity' => $item->quantity, 'remaining_quantity' => $item->quantity, 'cost' => $item->total, 'remaining_cost' => $item->total]);
        InventoryMovement::create(['document_id' => $doc->id, 'document_item_id' => $item->id, 'inventory_lot_id' => $lot->id, 'quantity' => $item->quantity, 'cost' => $item->total]);
    }

    private function consume(Document $doc, DocumentItem $item): string
    {
        $needed = $item->quantity;
        $cost = '0.00';
        $lots = InventoryLot::where('product_grade_id', $item->product_grade_id)->where('received_on', '<=', $doc->operational_date->toDateString())->where('remaining_quantity', '>', 0)->orderBy('received_on')->orderBy('id')->lockForUpdate()->get();
        foreach ($lots as $lot) {
            if (bccomp($needed, '0', 3) === 0) {
                break;
            }
            $take = bccomp($needed, $lot->remaining_quantity, 3) < 0 ? $needed : $lot->remaining_quantity;
            $part = bccomp($take, $lot->remaining_quantity, 3) === 0 ? $lot->remaining_cost : D::round(bcdiv(bcmul($lot->remaining_cost, $take, 8), $lot->remaining_quantity, 8));
            $lot->update(['remaining_quantity' => bcsub($lot->remaining_quantity, $take, 3), 'remaining_cost' => bcsub($lot->remaining_cost, $part, 2)]);
            InventoryMovement::create(['document_id' => $doc->id, 'document_item_id' => $item->id, 'inventory_lot_id' => $lot->id, 'quantity' => '-'.$take, 'cost' => '-'.$part]);
            $needed = bcsub($needed, $take, 3);
            $cost = bcadd($cost, $part, 2);
        }
        $this->require(bccomp($needed, '0', 3) === 0, 'Stok tidak cukup pada tanggal transaksi. Tidak ada stok yang dikurangi.');

        return $cost;
    }

    private function allocate(Document $payment, string $amount, string $type, array $requested): void
    {
        $q = Document::where('status', 'final')->where('operational_date', '<=', $payment->operational_date->toDateString())
            ->where(function ($q) use ($payment, $type) {
                $q->where(function ($q) use ($payment, $type) {
                    $q->where('type', $type)->where($type === 'fertilizer' ? 'related_party_id' : 'party_id', $payment->party_id);
                })
                    ->orWhere(function ($q) use ($payment, $type) {
                        $code = match ($type) {
                            'sale' => 'AR_CUSTOMER','purchase' => 'AP_FARMER','fertilizer' => 'AP_VENDOR','payroll' => 'AP_PAYROLL'
                        };
                        $q->where('type', 'opening')->where('party_id', $payment->party_id)->where('payload->account_code', $code);
                    });
            })->orderBy('operational_date')->orderBy('id')->lockForUpdate();
        $invoices = $q->get();
        $remaining = $amount;
        if ($requested) {
            $ids = array_column($requested, 'invoice_id');
            $this->require(count($ids) === count(array_unique($ids)), 'Nota alokasi tidak boleh berulang.');
            $this->require(bccomp(D::sum(array_map(fn ($r) => D::input($r['amount'] ?? '0'), $requested)), $amount, 2) === 0, 'Total alokasi harus sama dengan pembayaran.');
        }
        foreach ($invoices as $invoice) {
            if (bccomp($remaining, '0', 2) === 0) {
                break;
            }
            $due = $this->ledger->outstanding($invoice);
            if (bccomp($due, '0', 2) <= 0) {
                continue;
            }
            $row = collect($requested)->firstWhere('invoice_id', $invoice->id);
            if ($requested && ! $row) {
                continue;
            }
            $take = $row ? D::input($row['amount']) : (bccomp($remaining, $due, 2) < 0 ? $remaining : $due);
            $this->require(bccomp($take, $due, 2) <= 0 && bccomp($take, '0', 2) > 0, 'Alokasi melebihi sisa nota.');
            DB::table('payment_allocations')->insert(['payment_id' => $payment->id, 'invoice_id' => $invoice->id, 'amount' => $take, 'created_at' => now(), 'updated_at' => now()]);
            $remaining = bcsub($remaining, $take, 2);
        }
        $this->require(bccomp($remaining, '0', 2) === 0, 'Pembayaran melebihi nota yang belum lunas atau alokasi tidak sesuai pihak/tanggal.');
    }

    private function salesReturn(Document $doc, array $data): array
    {
        $sale = Document::with('items')->lockForUpdate()->findOrFail($doc->reference_id ?? 0);
        $this->require($sale->type === 'sale' && $sale->status === 'final', 'Retur wajib merujuk penjualan final.');
        $discounted = DB::table('payment_allocations as a')->join('documents as p', 'p.id', '=', 'a.payment_id')
            ->where('a.invoice_id', $sale->id)->where('p.type', 'customer_receipt')->where('p.status', 'final')->where('p.deduction', '>', 0)->exists();
        $this->require(! $discounted, 'Koreksi pembayaran berpotongan terlebih dahulu sebelum retur agar pengembalian uang tidak melebihi kesepakatan.');
        $this->require($sale->operational_date <= $doc->operational_date, 'Tanggal retur mendahului penjualan.');
        $this->require(! empty($doc->notes), 'Alasan retur wajib diisi.');
        $rows = Validator::make($data, ['items' => 'required|array|min:1', 'items.*.original_item_id' => 'required|integer', 'items.*.quantity' => 'required'])->validate()['items'];
        $this->require(count(array_unique(array_column($rows, 'original_item_id'))) === count($rows), 'Baris retur tidak boleh berulang.');
        $total = '0';
        $cost = '0';
        foreach ($rows as $row) {
            $original = $sale->items->firstWhere('id', $row['original_item_id']);
            $this->require((bool) $original, 'Baris tidak berasal dari nota ini.');
            $qty = D::input($row['quantity'], 3);
            $this->require(bccomp($qty, '0', 3) > 0, 'Berat retur harus positif.');
            $activeReturns = DocumentItem::where('original_item_id', $original->id)->whereHas('document', fn ($q) => $q->where('status', '!=', 'reversed'));
            $returned = D::sum((clone $activeReturns)->pluck('quantity'), 3);
            $this->require(bccomp(bcadd($returned, $qty, 3), $original->quantity, 3) <= 0, 'Retur melebihi berat terjual.');
            $priorValue = D::sum((clone $activeReturns)->pluck('total'));
            $value = bccomp(bcadd($returned, $qty, 3), $original->quantity, 3) === 0 ? bcsub($original->total, $priorValue, 2) : D::total($qty, $original->price);
            if (bccomp($value, bcsub($original->total, $priorValue, 2), 2) > 0) {
                $value = bcsub($original->total, $priorValue, 2);
            }
            $partCost = '0';
            $needed = $qty;
            $item = DocumentItem::create(['document_id' => $doc->id, 'product_grade_id' => $original->product_grade_id, 'quantity' => $qty, 'price' => $original->price, 'total' => $value, 'original_item_id' => $original->id]);
            foreach (InventoryMovement::where('document_item_id', $original->id)->where('quantity', '<', 0)->orderBy('id')->get() as $movement) {
                $prev = InventoryMovement::where('reverses_movement_id', $movement->id)->whereHas('document', fn ($q) => $q->where('status', '!=', 'reversed'))->get();
                $available = bcsub(ltrim($movement->quantity, '-'), D::sum($prev->pluck('quantity'), 3), 3);
                if (bccomp($available, '0', 3) <= 0 || bccomp($needed, '0', 3) === 0) {
                    continue;
                }
                $take = bccomp($needed, $available, 3) < 0 ? $needed : $available;
                $availableCost = bcsub(ltrim($movement->cost, '-'), D::sum($prev->pluck('cost')), 2);
                $restore = bccomp($take, $available, 3) === 0 ? $availableCost : D::round(bcdiv(bcmul($availableCost, $take, 8), $available, 8));
                $lot = InventoryLot::lockForUpdate()->findOrFail($movement->inventory_lot_id);
                $lot->update(['remaining_quantity' => bcadd($lot->remaining_quantity, $take, 3), 'remaining_cost' => bcadd($lot->remaining_cost, $restore, 2)]);
                InventoryMovement::create(['document_id' => $doc->id, 'document_item_id' => $item->id, 'inventory_lot_id' => $lot->id, 'quantity' => $take, 'cost' => $restore, 'reverses_movement_id' => $movement->id]);
                $partCost = bcadd($partCost, $restore, 2);
                $needed = bcsub($needed, $take, 3);
            }
            $this->require(bccomp($needed, '0', 3) === 0, 'Alokasi batch retur tidak lengkap.');
            $item->update(['cost' => $partCost]);
            $total = bcadd($total, $value, 2);
            $cost = bcadd($cost, $partCost, 2);
        }
        $due = $this->ledger->outstanding($sale);
        $credit = bccomp($total, $due, 2) <= 0 ? $total : $due;
        $refund = bcsub($total, $credit, 2);
        if (bccomp($credit, '0', 2) > 0) {
            DB::table('payment_allocations')->insert(['payment_id' => $doc->id, 'invoice_id' => $sale->id, 'amount' => $credit, 'created_at' => now(), 'updated_at' => now()]);
        }
        $l = fn (...$args) => $this->ledger->line(...$args);
        $lines = [$l('REVENUE', $total), $l('AR_CUSTOMER', '0', $credit, $sale->party_id), $l('INVENTORY', $cost), $l('COGS', '0', $cost)];
        if (bccomp($refund, '0', 2) > 0) {
            $lines[] = $l('CASH', '0', $refund, null, $this->cash($doc));
        }
        $doc->party_id = $sale->party_id;

        return [$lines, $total, $cost, $refund];
    }

    private function reverse(Document $doc): array
    {
        $original = Document::with('movements')->lockForUpdate()->findOrFail($doc->reference_id ?? 0);
        $this->require($original->type !== 'farm_close', 'Biaya akhir periode yang sudah ditutup tidak dapat dibatalkan lewat koreksi nota.');
        if (in_array($original->type, ['farm_expense', 'harvest', 'payroll'], true) && $original->crop_cycle_id) {
            $closed = DB::table('crop_cycles as c')->join('farm_periods as p', 'p.id', '=', 'c.farm_period_id')->where('c.id', $original->crop_cycle_id)->whereNotNull('p.ended_on')->exists();
            $this->require(! $closed, 'Catatan periode ladang yang sudah ditutup tidak dapat diubah.');
        }
        $this->require($original->status === 'final' && $original->type !== 'reversal', 'Transaksi ini tidak dapat direversal.');
        $this->require($doc->operational_date >= $original->operational_date, 'Koreksi tidak boleh mendahului transaksi lama.');
        $this->require(! empty($doc->notes), 'Alasan koreksi wajib diisi.');
        $this->require(! DB::table('payment_allocations')->where('invoice_id', $original->id)->exists() && ! Document::where('reference_id', $original->id)->where('id', '!=', $doc->id)->exists(), 'Transaksi sudah memiliki pembayaran/retur/koreksi. Koreksi transaksi terkait terlebih dahulu.');
        foreach (DB::table('payment_allocations')->where('payment_id', $original->id)->get() as $allocation) {
            DB::table('payment_allocations')->insert(['payment_id' => $doc->id, 'invoice_id' => $allocation->invoice_id, 'amount' => bcsub('0', $allocation->amount, 2), 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ($original->movements as $m) {
            $lot = InventoryLot::lockForUpdate()->findOrFail($m->inventory_lot_id);
            $this->require(! InventoryMovement::where('inventory_lot_id',$lot->id)->where('id','>',$m->id)->whereNotIn('document_id',[$original->id, $doc->id])->exists(), 'Batch sudah bergerak lagi. Koreksi harus dimulai dari transaksi terakhir batch.');
            $qty = bcsub($lot->remaining_quantity,$m->quantity,3);
            $cost = bcsub($lot->remaining_cost,$m->cost,2);
            $this->require(bccomp($qty,'0',3) >= 0 && bccomp($cost,'0',2) >= 0,'Koreksi menyebabkan stok negatif.');
            $lot->update(['remaining_quantity' => $qty, 'remaining_cost' => $cost]);
            InventoryMovement::create(['document_id' => $doc->id, 'inventory_lot_id' => $lot->id, 'quantity' => bcsub('0',$m->quantity,3), 'cost' => bcsub('0',$m->cost,2), 'reverses_movement_id' => $m->id]);
        }
        $entries = DB::table('journal_lines as l')->join('journal_entries as j','j.id','=','l.journal_entry_id')->where('j.document_id',$original->id)->select('l.*')->get();
        $lines = $entries->map(fn ($r) => $this->ledger->line($r->account_code,$r->credit,$r->debit,$r->party_id,$r->cash_account_id,$r->crop_cycle_id) + ['product_grade_id' => $r->product_grade_id])->all();
        $original->update(['status' => 'reversed']);
        $doc->total = $original->total;
        $doc->party_id = $original->party_id;

        return $lines;
    }

    private function cycle(?int $id): void
    {
        $this->require((bool) DB::table('crop_cycles')->where('id',$id)->where('active',true)->exists(),'Pilih periode tanam yang masih berjalan.');
    }

    public function require(bool $condition,string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['transaction' => $message]);
        }
    }

    public function audit(?int $user,string $action,string $entity,?int $id,?array $before,?array $after,?string $reason = null): void
    {
        DB::table('audit_logs')->insert(['user_id' => $user, 'action' => $action, 'entity_type' => $entity, 'entity_id' => $id, 'before' => $before ? json_encode($before) : null, 'after' => $after ? json_encode($after) : null, 'reason' => $reason, 'created_at' => now()]);
    }
}
