<?php

namespace App\Services;

use App\Models\Document;
use App\Models\InventoryLot;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StockCorrections
{
    public function snapshot(int $grade): array
    {
        $query = InventoryLot::where('product_grade_id', $grade)->where('received_on', '<=', today()->toDateString());
        $totals = (clone $query)->where('remaining_quantity', '>', 0)
            ->selectRaw('COALESCE(SUM(remaining_quantity),0) as quantity, COALESCE(SUM(remaining_cost),0) as cost')->first();
        $quantity = bcadd((string) $totals->quantity, '0', 3);
        $unitCost = null;
        if (bccomp($quantity, '0', 3) > 0) {
            $unitCost = Decimal::round(bcdiv((string) $totals->cost, $quantity, 8));
        } elseif ($lot = $query->where('quantity', '>', 0)
            ->whereHas('item.document', fn ($source) => $source->where('status', 'final')->whereNotNull('finalized_at'))
            ->orderByDesc('received_on')->orderByDesc('id')->first()) {
            $unitCost = Decimal::round(bcdiv((string) $lot->cost, (string) $lot->quantity, 8));
        }

        return ['quantity' => $quantity, 'unit_cost' => $unitCost];
    }

    public function save(User $actor, array $input): ?Document
    {
        Gate::forUser($actor)->authorize('transact', 'adjustment');
        $input = validator(['form' => $input], [
            'form.product_grade_id' => ['required', 'integer', Rule::exists('product_grades', 'id')->where('active', true)
                ->whereIn('product_id', DB::table('products')->where('active', true)->select('id'))],
            'form.actual_quantity' => ['required', 'regex:/^\d{1,11}(?:[.,]\d{1,3})?$/D'],
            'form.expected_quantity' => ['required', 'regex:/^\d{1,11}(?:[.,]\d{1,3})?$/D'],
            'form.idempotency_key' => 'required|uuid', 'form.notes' => 'nullable|string|max:500',
            'form.unit_cost' => ['nullable', 'regex:/^\d{1,11}(?:[.,]\d{1,2})?$/D'],
        ], [
            'form.product_grade_id.required' => 'Pilih sayur yang akan disesuaikan.',
            'form.product_grade_id.exists' => 'Pilih sayur dan grade yang masih aktif.',
            'form.actual_quantity.required' => 'Isi berat sebenarnya setelah ditimbang.',
            'form.actual_quantity.regex' => 'Gunakan berat nol atau positif, maksimal 3 angka desimal.',
            'form.unit_cost.regex' => 'Gunakan modal per kg yang valid, maksimal 2 angka desimal.',
        ])->validate()['form'];
        $grade = (int) $input['product_grade_id'];
        $actual = Decimal::input($input['actual_quantity'], 3);
        $expected = Decimal::input($input['expected_quantity'], 3);
        $note = trim($input['notes'] ?? '');
        $fingerprint = hash('sha256', json_encode([$grade, $actual, $expected, $note, $input['unit_cost'] ?? ''], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $input, $grade, $actual, $expected, $note, $fingerprint) {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            if ($existing = Document::where('idempotency_key', $input['idempotency_key'])->first()) {
                if ($existing->type !== 'adjustment' || $existing->status !== 'final' || ($existing->payload['stock_count']['request_hash'] ?? null) !== $fingerprint) {
                    throw ValidationException::withMessages(['form.actual_quantity' => 'Permintaan ini sudah dipakai. Buka ulang penyesuaian stok.']);
                }

                return $existing;
            }
            $snapshot = $this->snapshot($grade);
            if (bccomp($snapshot['quantity'], $expected, 3) !== 0) {
                throw ValidationException::withMessages(['form.stock_snapshot' => 'Stok berubah sejak formulir dibuka. Angka terbaru sudah dimuat; periksa berat lalu simpan kembali.']);
            }
            $difference = bcsub($actual, $expected, 3);
            $comparison = bccomp($difference, '0', 3);
            if ($comparison === 0) {
                return null;
            }
            $price = $snapshot['unit_cost'] ?? '0.00';
            if ($comparison > 0 && $snapshot['unit_cost'] === null) {
                if (empty($input['unit_cost']) || bccomp(Decimal::input($input['unit_cost']), '0', 2) <= 0) {
                    throw ValidationException::withMessages(['form.unit_cost' => 'Belum ada riwayat modal. Isi modal per kg untuk stok tambahan ini.']);
                }
                $price = Decimal::input($input['unit_cost']);
            }
            $notes = (config('warehouse.simulation') ? 'SIMULASI Payakumbuh — ' : '')
                .'Hasil timbang ulang: tercatat '.$expected.' kg; sebenarnya '.$actual.' kg.'.($note !== '' ? ' '.$note : '');
            $document = app(Warehouse::class)->submit($actor, 'adjustment', [
                'operational_date' => today()->toDateString(), 'status' => 'final', 'idempotency_key' => $input['idempotency_key'],
                'direction' => $comparison > 0 ? 'in' : 'out', 'notes' => $notes,
                'items' => [['product_grade_id' => $grade, 'quantity' => ltrim($difference, '-'), 'price' => $comparison > 0 ? $price : '0']],
            ]);
            $document->update(['payload' => $document->payload + ['stock_count' => [
                'before' => $expected, 'actual' => $actual, 'request_hash' => $fingerprint,
            ]]]);

            return $document;
        }, 3);
    }
}
