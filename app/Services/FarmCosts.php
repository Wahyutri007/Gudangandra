<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FarmCosts
{
    public function nextHarvest(int $farm, int $product): int
    {
        $period = app(FarmPeriods::class)->current($farm);
        $last = DB::table('document_items as i')->join('documents as d', 'd.id', '=', 'i.document_id')
            ->join('crop_cycles as c', 'c.id', '=', 'd.crop_cycle_id')->join('product_grades as g', 'g.id', '=', 'i.product_grade_id')
            ->where('d.type', 'harvest')->where('d.status', 'final')->whereNotNull('d.finalized_at')->where('c.farm_id', $farm)
            ->when($period, fn ($q) => $q->where('c.farm_period_id', $period->id))->where('g.product_id', $product)->max('i.harvest_number');

        return min(65535, (int) $last + 1);
    }

    public function farmName(?int $cycle): ?string
    {
        return $cycle ? DB::table('crop_cycles as c')->join('farms as f', 'f.id', '=', 'c.farm_id')->where('c.id', $cycle)->value('f.name') : null;
    }

    public static function isWage(string $name): bool
    {
        return (bool) preg_match('/\b(upah|gaji|honor|honorarium)\b|tenaga\s+kerja/iu', $name);
    }

    public function cycleForFarm(int $farm, string $date): int
    {
        if (! DB::table('farms')->where('id', $farm)->where('active', true)->exists()) {
            throw ValidationException::withMessages(['form.farm_id' => 'Pilih ladang yang masih aktif.']);
        }
        $period = app(FarmPeriods::class)->current($farm);
        if (! $period && DB::table('farm_periods')->where('farm_id', $farm)->exists()) {
            throw ValidationException::withMessages(['form.farm_id' => 'Panen ladang ini sudah ditutup. Mulai tanam baru sebelum mencatat biaya atau panen berikutnya.']);
        }
        if ($period && $date < $period->started_on) throw ValidationException::withMessages(['form.operational_date' => 'Tanggal transaksi tidak boleh mendahului awal periode tanam.']);
        $cycle = DB::table('crop_cycles')->where('farm_id', $farm)->where('active', true)
            ->when($period, fn ($q) => $q->where('farm_period_id', $period->id))->orderBy('id')->value('id');

        return $cycle ? (int) $cycle : DB::table('crop_cycles')->insertGetId([
            'farm_id' => $farm, 'farm_period_id' => $period?->id, 'name' => 'Biaya ladang', 'started_on' => $date, 'active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function harvestCredits(int $farm, string $amount, string $date): array
    {
        $period = app(FarmPeriods::class)->current($farm);
        $balances = DB::table('journal_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->join('crop_cycles as c', 'c.id', '=', 'l.crop_cycle_id')->where('c.farm_id', $farm)
            ->where('l.account_code', 'FARM_WIP')->where('j.operational_date', '<=', $date)
            ->when($period, fn ($q) => $q->where('c.farm_period_id', $period->id))
            ->select('l.crop_cycle_id')->selectRaw('SUM(l.debit-l.credit) as balance')
            ->groupBy('l.crop_cycle_id')->havingRaw('SUM(l.debit-l.credit)>0')->orderBy('l.crop_cycle_id')->get();
        $remaining = $amount;
        $lines = [];
        foreach ($balances as $balance) {
            if (bccomp($remaining, '0', 2) === 0) {
                break;
            }
            $take = bccomp((string) $balance->balance, $remaining, 2) < 0 ? (string) $balance->balance : $remaining;
            $lines[] = app(Ledger::class)->line('FARM_WIP', '0', $take, cycle: (int) $balance->crop_cycle_id);
            $remaining = bcsub($remaining, $take, 2);
        }
        if (bccomp($remaining, '0', 2) !== 0) {
            throw ValidationException::withMessages(['transaction' => 'Biaya panen melebihi biaya bahan ladang ini yang belum dipindahkan ke stok.']);
        }

        return $lines;
    }
}
