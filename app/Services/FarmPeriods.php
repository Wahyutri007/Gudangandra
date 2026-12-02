<?php

namespace App\Services;

use App\Models\Document;
use App\Models\User;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FarmPeriods
{
    public function current(int $farm): ?object
    {
        return DB::table('farm_periods')->where('farm_id', $farm)->whereNull('ended_on')->first();
    }

    public function productIds(int $farm): Collection
    {
        $period = $this->current($farm);
        if ($period) {
            return DB::table('farm_period_products')->where('farm_period_id', $period->id)->pluck('product_id');
        }
        if (DB::table('farm_periods')->where('farm_id', $farm)->exists()) {
            return collect();
        }

        return DB::table('farm_products')->where('farm_id', $farm)->pluck('product_id');
    }

    public function used(int $period): bool
    {
        return Document::whereIn('crop_cycle_id', DB::table('crop_cycles')->where('farm_period_id', $period)->select('id'))->exists();
    }

    public function balances(int $period, ?string $through = null): Collection
    {
        return DB::table('journal_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->join('crop_cycles as c', 'c.id', '=', 'l.crop_cycle_id')->where('c.farm_period_id', $period)->where('l.account_code', 'FARM_WIP')
            ->when($through, fn ($q) => $q->where('j.operational_date', '<=', $through))->select('l.crop_cycle_id')
            ->selectRaw('SUM(l.debit-l.credit) as balance')->groupBy('l.crop_cycle_id')->havingRaw('SUM(l.debit-l.credit)>0')->get();
    }

    public function start(User $user, int $farm, string $date, array $products): object
    {
        Gate::forUser($user)->authorize('manage');
        validator(['started_on' => $date, 'product_ids' => $products], [
            'started_on' => 'required|date_format:Y-m-d|before_or_equal:today', 'product_ids' => 'required|array|min:1|max:100',
            'product_ids.*' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->where('active', true)],
        ])->validate();

        return DB::transaction(function () use ($user, $farm, $date, $products) {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            abort_unless(DB::table('farms')->where('id', $farm)->where('active', true)->exists(), 404);
            $last = DB::table('farm_periods')->where('farm_id', $farm)->orderByDesc('number')->first();
            if ($this->current($farm) || ($last && $date < $last->ended_on)) {
                throw ValidationException::withMessages(['started_on' => 'Selesaikan periode berjalan. Tanggal tanam baru tidak boleh mendahului akhir periode sebelumnya.']);
            }
            $legacyPools = DB::table('crop_cycles')->where('farm_id', $farm)->whereNull('farm_period_id');
            if (! $last && ($legacyStart = (clone $legacyPools)->min('started_on'))) {
                $date = min($date, $legacyStart);
                $this->requireRecordedPlants((clone $legacyPools)->pluck('id')->all(), $products);
            }
            $id = DB::table('farm_periods')->insertGetId(['farm_id' => $farm, 'number' => ($last?->number ?? 0) + 1,
                'started_on' => $date, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($products as $product) {
                DB::table('farm_period_products')->insert(['farm_period_id' => $id, 'product_id' => $product]);
            }
            if (! $last) {
                $legacyPools->update(['farm_period_id' => $id]);
            }
            DB::table('crop_cycles')->insert(['farm_id' => $farm, 'farm_period_id' => $id, 'name' => 'Periode '.(($last?->number ?? 0) + 1), 'started_on' => $date, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            $this->syncCurrentProducts($farm, $products);
            $period = DB::table('farm_periods')->find($id);
            app(Warehouse::class)->audit($user->id, 'farm_period.start', 'farm_periods', $id, null, (array) $period + ['product_ids' => $products]);

            return $period;
        }, 3);
    }

    public function updatePlants(User $user, int $farm, string $date, array $products): void
    {
        Gate::forUser($user)->authorize('manage');
        DB::transaction(function () use ($user, $farm, $date, $products) {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            $this->replacePlants($user, $farm, $date, $products);
        }, 3);
    }

    private function replacePlants(User $user, int $farm, string $date, array $products): void
    {
        $period = $this->current($farm);
        if (! $period) {
            if (DB::table('farm_periods')->where('farm_id', $farm)->exists()) {
                throw ValidationException::withMessages(['product_ids' => 'Mulai tanam baru untuk mengganti tanaman setelah panen selesai.']);
            }
            if ($products) {
                $this->start($user, $farm, $date, $products);
            }

            return;
        }
        $old = $this->productIds($farm)->map(fn ($id) => (int) $id)->sort()->values()->all();
        $new = collect($products)->map(fn ($id) => (int) $id)->sort()->values()->all();
        if ($old === $new) {
            return;
        }
        if ($old && $this->used($period->id)) {
            throw ValidationException::withMessages(['product_ids' => 'Tanaman periode ini sudah dipakai pada catatan. Tutup panen, lalu mulai tanam baru untuk mengganti tanaman.']);
        }
        validator(['product_ids' => $new], ['product_ids' => 'required|array|min:1', 'product_ids.*' => 'required|integer|distinct|exists:products,id'])->validate();
        $this->requireRecordedPlants(DB::table('crop_cycles')->where('farm_period_id', $period->id)->pluck('id')->all(), $new);
        DB::table('farm_period_products')->where('farm_period_id', $period->id)->delete();
        foreach ($new as $product) {
            DB::table('farm_period_products')->insert(['farm_period_id' => $period->id, 'product_id' => $product]);
        }
        $this->syncCurrentProducts($farm, $new);
    }

    private function requireRecordedPlants(array $cycles, array $products): void
    {
        $recorded = DB::table('document_items as i')->join('documents as d', 'd.id', '=', 'i.document_id')
            ->join('product_grades as g', 'g.id', '=', 'i.product_grade_id')->whereIn('d.crop_cycle_id', $cycles)
            ->where('d.type', 'harvest')->distinct()->pluck('g.product_id');
        if ($recorded->diff($products)->isNotEmpty()) {
            throw ValidationException::withMessages(['product_ids' => 'Sertakan semua sayur yang sudah tercatat pada panen ladang ini agar riwayat lama tetap sesuai.']);
        }
    }

    private function syncCurrentProducts(int $farm, array $products): void
    {
        DB::table('farm_products')->where('farm_id', $farm)->delete();
        foreach ($products as $product) {
            DB::table('farm_products')->insert(['farm_id' => $farm, 'product_id' => $product]);
        }
    }

    public function close(User $user, int $farm, int $id, string $date, ?string $expectedBalance = null): object
    {
        Gate::forUser($user)->authorize('manage');
        validator(['ended_on' => $date], ['ended_on' => 'required|date_format:Y-m-d|before_or_equal:today'])->validate();

        return DB::transaction(function () use ($user, $farm, $id, $date, $expectedBalance) {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            $period = DB::table('farm_periods')->where('farm_id', $farm)->where('id', $id)->first();
            abort_unless($period, 404);
            if ($period->ended_on) {
                return $period;
            }
            if (Document::whereIn('crop_cycle_id', DB::table('crop_cycles')->where('farm_period_id', $id)->select('id'))->whereIn('status', ['draft', 'waiting'])->exists()) {
                throw ValidationException::withMessages(['ended_on' => 'Masih ada catatan sementara pada periode ini. Selesaikan catatan tersebut sebelum menutup panen.']);
            }
            $latest = Document::whereIn('crop_cycle_id', DB::table('crop_cycles')->where('farm_period_id', $id)->select('id'))->whereNotNull('finalized_at')->max('operational_date');
            if ($date < $period->started_on || ($latest && $date < $latest)) {
                throw ValidationException::withMessages(['ended_on' => 'Tanggal selesai tidak boleh mendahului tanggal tanam atau catatan terakhir periode ini.']);
            }
            $amount = Decimal::sum($this->balances($id)->pluck('balance'));
            if ($expectedBalance !== null && bccomp($expectedBalance, $amount, 2) !== 0) {
                throw ValidationException::withMessages(['ended_on' => 'Sisa biaya berubah sejak halaman dibuka. Muat ulang dan periksa biaya akhir sebelum menutup panen.']);
            }
            $document = null;
            if (bccomp($amount, '0', 2) > 0) {
                $document = app(Warehouse::class)->submit($user, 'farm_close', ['farm_id' => $farm, 'farm_period_id' => $id,
                    'operational_date' => $date, 'status' => 'final', 'idempotency_key' => (string) Str::uuid(), 'notes' => 'Biaya akhir periode '.$period->number.'; sisa biaya produksi tidak dibawa ke tanam baru.']);
            }
            DB::table('farm_periods')->where('id', $id)->update(['ended_on' => $date, 'close_document_id' => $document?->id, 'updated_at' => now()]);
            DB::table('crop_cycles')->where('farm_period_id', $id)->update(['active' => false, 'ended_on' => $date, 'updated_at' => now()]);
            $after = DB::table('farm_periods')->find($id);
            app(Warehouse::class)->audit($user->id, 'farm_period.close', 'farm_periods', $id, (array) $period, (array) $after);

            return $after;
        }, 3);
    }

    public function history(?int $farm = null): Collection
    {
        $periods = DB::table('farm_periods as p')->join('farms as f', 'f.id', '=', 'p.farm_id')->when($farm, fn ($q) => $q->where('p.farm_id', $farm))
            ->select('p.*', 'f.name as farm')->orderBy('f.name')->orderByDesc('p.number')->get();
        $plants = DB::table('farm_period_products as pp')->join('products as p', 'p.id', '=', 'pp.product_id')
            ->whereIn('pp.farm_period_id', $periods->pluck('id'))->select('pp.farm_period_id', 'p.name')->get()->groupBy('farm_period_id');

        return $periods->map(function ($period) use ($plants) {
            $period->plants = ($plants[$period->id] ?? collect())->pluck('name')->implode(', ');
            $period->days = (int) Carbon::parse($period->started_on)->diffInDays(Carbon::parse($period->ended_on ?: today()->toDateString())) + 1;

            return $period;
        });
    }
}
