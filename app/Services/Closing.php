<?php

namespace App\Services;

use App\Models\DailyClosing;
use App\Models\Document;
use App\Models\User;
use App\Support\Decimal as D;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class Closing
{
    public function close(string $date, bool $manual = false, ?User $user = null): DailyClosing
    {
        validator(['date' => $date], ['date' => 'required|date_format:Y-m-d|before_or_equal:today'])->validate();
        if (! $manual) {
            app(Warehouse::class)->require($date < today()->toDateString(), 'Penutupan otomatis hanya untuk hari yang sudah berakhir.');
        }

        return DB::transaction(function () use ($date, $manual, $user) {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            $period = DailyClosing::firstOrCreate(['operational_date' => $date]);
            if ($period->status !== 'open') {
                return $period;
            }
            $summary = app(Reports::class)->summary($date, $date);
            $summary['draft_count'] = Document::whereDate('operational_date', $date)->whereIn('status', ['draft', 'waiting'])->count();
            $debit = D::sum(DB::table('journal_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')->where('j.operational_date', '<=', $date)->pluck('debit'));
            $credit = D::sum(DB::table('journal_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')->where('j.operational_date', '<=', $date)->pluck('credit'));
            $stockValue = D::sum(app(Reports::class)->stock($date)->get()->pluck('value'));
            $valid = bccomp($debit, $credit, 2) === 0 && bccomp($stockValue, $summary['inventory'], 2) === 0;
            $summary['journal_balanced'] = $valid;
            $period->update(['status' => $valid ? ($manual ? 'manual' : 'auto_unverified') : 'review', 'summary' => $summary, 'closed_at' => now(), 'closed_by' => $user?->id, 'message' => $valid ? ($summary['draft_count'] ? 'Masih ada draft; draft tidak difinalisasi.' : null) : 'Selisih jurnal/persediaan memerlukan pemeriksaan.']);
            app(Warehouse::class)->audit($user?->id, 'closing.'.($manual ? 'manual' : 'automatic'), 'daily_closing', $period->id, null, $period->toArray());
            Log::info('warehouse.close', ['date' => $date, 'status' => $period->status]);

            return $period;
        }, 3);
    }

    public function recover(): int
    {
        $first = Document::min('operational_date');
        if (! $first) {
            return 0;
        }
        $closed = DailyClosing::where('status', '!=', 'open')->whereDate('operational_date', '<', today())->pluck('operational_date')->mapWithKeys(fn ($date) => [Carbon::parse($date)->toDateString() => true])->all();
        $date = Carbon::parse($first)->startOfDay();
        $count = 0;
        while ($date->lt(today()) && $count < 366) {
            if (! isset($closed[$date->toDateString()])) {
                $this->close($date->toDateString());
                $count++;
            } $date->addDay();
        }

        return $count;
    }

    public function verify(DailyClosing $closing, User $user, array $actual): void
    {
        DB::transaction(function () use ($closing, $user, $actual) {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            $closing->refresh();
            app(Warehouse::class)->require($closing->status !== 'open' && ! $closing->verified_at, 'Buku harus sudah ditutup dan belum diverifikasi.');
            $values = [];
            $matched = true;
            foreach ($closing->summary['cash'] as $cash) {
                app(Warehouse::class)->require(array_key_exists($cash['id'], $actual), 'Isi hasil hitung semua rekening.');
                $physical = D::input($actual[$cash['id']]);
                $difference = bcsub($physical, $cash['balance'], 2);
                if (bccomp($difference, '0', 2) !== 0) {
                    $matched = false;
                }
                $values[] = $cash + ['actual' => $physical, 'difference' => $difference];
            }
            $closing->update(['cash_verification' => $values, 'verified_by' => $user->id, 'verified_at' => now(), 'status' => $matched && $closing->summary['journal_balanced'] ? 'verified' : 'review']);
            app(Warehouse::class)->audit($user->id,'closing.verify','daily_closing',$closing->id,null,$closing->toArray());
        });
    }
}
