<?php

namespace App\Services;

use App\Models\Document;
use App\Models\FarmerCrop;
use App\Models\ProductGrade;
use App\Models\User;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FarmerCrops
{
    public const STATUSES = ['planned' => 'Rencana tanam', 'growing' => 'Sedang tumbuh', 'harvesting' => 'Sedang panen', 'finished' => 'Panen selesai', 'failed' => 'Gagal panen'];

    public const CONDITIONS = ['healthy' => 'Baik', 'pest' => 'Hama / penyakit', 'drought' => 'Kekeringan', 'flood' => 'Tergenang / banjir', 'other' => 'Gangguan lainnya'];

    public const ACTIVE = ['planned', 'growing', 'harvesting'];

    public function save(User $user, array $input, ?FarmerCrop $crop = null): FarmerCrop
    {
        Gate::forUser($user)->authorize('manage');
        foreach (['area_m2', 'expected_kg'] as $key) {
            if (isset($input[$key]) && $input[$key] !== '') {
                $input[$key] = Decimal::input((string) $input[$key], $key === 'area_m2' ? 2 : 3);
            }
        }
        $data = validator($input, [
            'party_id' => ['required', 'integer', Rule::exists('parties', 'id')->where('type', 'farmer')
                ->where(fn ($q) => $q->where('active', true)->orWhere('id', $crop?->party_id ?? 0))],
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')
                ->where(fn ($q) => $q->where('active', true)->orWhere('id', $crop?->product_id ?? 0))],
            'name' => 'required|string|max:200', 'location' => 'required|string|max:255',
            'latitude' => 'nullable|numeric|between:-90,90|required_with:longitude',
            'longitude' => 'nullable|numeric|between:-180,180|required_with:latitude',
            'area_m2' => 'nullable|numeric|gt:0|max:999999999999',
            'expected_kg' => 'nullable|numeric|gt:0|max:999999999999',
            'planted_on' => 'required|date_format:Y-m-d',
            'first_harvest_on' => 'required|date_format:Y-m-d|after_or_equal:planted_on',
            'last_harvest_on' => 'required|date_format:Y-m-d|after_or_equal:first_harvest_on',
            'harvest_interval_days' => 'required|integer|between:1,365',
            'expected_harvests' => 'required|integer|between:1,365',
            'status' => ['required', Rule::in(array_keys(self::STATUSES))],
            'condition' => ['required', Rule::in(array_keys(self::CONDITIONS))],
            'finished_on' => 'nullable|required_if:status,finished,failed|date_format:Y-m-d|after_or_equal:planted_on|before_or_equal:today',
            'notes' => 'nullable|string|max:2000',
        ])->validate();
        foreach (['latitude', 'longitude', 'area_m2', 'expected_kg', 'finished_on'] as $key) {
            $data[$key] = ($data[$key] ?? '') === '' ? null : $data[$key];
        }
        if (in_array($data['status'], self::ACTIVE, true)) {
            $data['finished_on'] = null;
        }
        $scheduledLast = Carbon::parse($data['first_harvest_on'])->addDays(((int) $data['expected_harvests'] - 1) * (int) $data['harvest_interval_days']);
        if ($scheduledLast->toDateString() > $data['last_harvest_on']) {
            throw ValidationException::withMessages(['last_harvest_on' => 'Tanggal terakhir belum mencakup jumlah petik dan jarak antar panen yang diisi. Sesuaikan jadwalnya.']);
        }

        return DB::transaction(function () use ($user, $data, $crop) {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            $crop = $crop ? FarmerCrop::lockForUpdate()->findOrFail($crop->id) : new FarmerCrop;
            if ($crop->exists && $crop->items()->exists()) {
                if ((int) $crop->party_id !== (int) $data['party_id'] || (int) $crop->product_id !== (int) $data['product_id']) {
                    throw ValidationException::withMessages(['party_id' => 'Petani dan sayur musim yang sudah dipakai pada nota tidak dapat diganti. Buat musim baru.']);
                }
                $last = $this->received($crop->id)->max('d.operational_date');
                if ($data['finished_on'] && $last && $data['finished_on'] < $last) {
                    throw ValidationException::withMessages(['finished_on' => 'Tanggal selesai tidak boleh sebelum barang masuk terakhir.']);
                }
            }
            $before = $crop->exists ? $crop->toArray() : null;
            $crop->fill($data)->save();
            app(Warehouse::class)->audit($user->id, 'farmer_crop.save', 'farmer_crop', $crop->id, $before, $crop->toArray());

            return $crop->fresh();
        });
    }

    public function received(?int $cropId = null, ?string $through = null)
    {
        return DB::table('document_items as i')->join('documents as d', 'd.id', '=', 'i.document_id')
            ->where('d.type', 'purchase')->where('d.status', 'final')->whereNotNull('d.finalized_at')
            ->when($cropId, fn ($q) => $q->where('i.farmer_crop_id', $cropId))
            ->when($through, fn ($q) => $q->where('d.operational_date', '<=', $through));
    }

    public function summary(FarmerCrop $crop, ?string $through = null): array
    {
        $picks = $this->received($crop->id, $through ?? today()->toDateString())
            ->selectRaw('i.harvest_number, MIN(d.operational_date) as first_date, MAX(d.operational_date) as last_date, SUM(i.quantity) as quantity, SUM(i.total) as value')
            ->selectRaw("SUM(CASE WHEN i.disposition='saleable' THEN i.quantity ELSE 0 END) as saleable_kg")
            ->groupBy('i.harvest_number')->orderBy('i.harvest_number')->get();

        return [
            'days' => $this->received($crop->id, $through ?? today()->toDateString())
                ->select('d.operational_date')
                ->selectRaw('SUM(i.quantity) as quantity, SUM(i.total) as value, COUNT(DISTINCT d.id) as receipt_count')
                ->selectRaw("SUM(CASE WHEN i.disposition='saleable' THEN i.quantity ELSE 0 END) as saleable_kg")
                ->groupBy('d.operational_date')->orderBy('d.operational_date')->get(),
            'picks' => $picks, 'quantity' => Decimal::sum($picks->pluck('quantity'), 3),
            'value' => Decimal::sum($picks->pluck('value')),
            'saleable_kg' => Decimal::sum($picks->pluck('saleable_kg'), 3),
            'documents' => $this->received($crop->id, $through ?? today()->toDateString())
                ->select('d.id', 'd.number', 'd.operational_date', 'i.harvest_number', 'i.quantity', 'i.price', 'i.total', 'i.disposition')
                ->orderBy('d.operational_date')->orderBy('d.id')->get(),
        ];
    }

    public function nextHarvest(int $cropId): int
    {
        return 1 + (int) $this->received($cropId, today()->toDateString())->max('i.harvest_number');
    }

    public function current(int $party, int $product): ?FarmerCrop
    {
        return FarmerCrop::where('party_id', $party)->where('product_id', $product)
            ->whereIn('status', self::ACTIVE)->latest('id')->first();
    }

    public function finish(User $user, FarmerCrop $crop, array $input): FarmerCrop
    {
        Gate::forUser($user)->authorize('manage');
        $data = validator($input, ['finished_on' => 'required|date_format:Y-m-d|before_or_equal:today'])->validate();

        return DB::transaction(function () use ($user, $crop, $data) {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            $crop = FarmerCrop::lockForUpdate()->findOrFail($crop->id);
            $last = $this->received($crop->id)->max('d.operational_date');
            if ($data['finished_on'] < ($last ?: $crop->first_harvest_on->toDateString())) {
                throw ValidationException::withMessages(['finished_on' => 'Tanggal selesai tidak boleh sebelum hasil masuk terakhir.']);
            }
            if ($crop->status === 'finished') {
                return $crop;
            }
            $before = $crop->toArray();
            $crop->update(['status' => 'finished', 'finished_on' => $data['finished_on']]);
            app(Warehouse::class)->audit($user->id, 'farmer_harvest.finish', 'farmer_crop', $crop->id, $before, $crop->fresh()->toArray());

            return $crop->fresh();
        });
    }

    public function validateItem(Document $doc, ProductGrade $grade, array $row, int $index): array
    {
        $id = $row['farmer_crop_id'] ?? null;
        $number = $row['harvest_number'] ?? null;
        $byDate = ($doc->payload['harvest_tracking'] ?? null) === 'date';
        $field = 'form.items.'.$index.'.';
        $fail = static function (string $key, string $message) use ($field): never {
            throw ValidationException::withMessages([$field.$key => $message]);
        };
        if ($doc->type === 'harvest') {
            if ($id) $fail('farmer_crop_id', 'Panen ladang sendiri tidak menggunakan rangkaian panen petani.');
            $cycle = DB::table('crop_cycles')->find($doc->crop_cycle_id);
            $period = $cycle?->farm_period_id ? DB::table('farm_periods')->find($cycle->farm_period_id) : null;
            if ($period && ($period->ended_on || $doc->operational_date->toDateString() < $period->started_on)) $fail('product_grade_id', 'Pilih periode tanam yang masih berjalan dan tanggal yang sesuai.');
            $products = $period ? DB::table('farm_period_products')->where('farm_period_id', $period->id)->pluck('product_id') : app(FarmPeriods::class)->productIds((int) $cycle?->farm_id);
            if (($period || $products->isNotEmpty()) && ! $products->contains($grade->product_id)) $fail('product_grade_id', 'Sayur ini tidak ditanam pada periode ladang yang dipilih.');
            if ($byDate) return ['farmer_crop_id' => null, 'harvest_number' => null];
            if (! array_key_exists('harvest_number', $row)) {
                $farm = DB::table('crop_cycles')->where('id', $doc->crop_cycle_id)->value('farm_id');
                $number = app(FarmCosts::class)->nextHarvest((int) $farm, $grade->product_id);
            }
            if (! is_scalar($number) || ! filter_var($number, FILTER_VALIDATE_INT) || (int) $number < 1 || (int) $number > 65535) {
                $fail('harvest_number', 'Isi nomor panen dari 1 sampai 65535.');
            }
            return ['farmer_crop_id' => null, 'harvest_number' => (int) $number];
        }
        if ($doc->type !== 'purchase') {
            if ($id || $number) {
                $fail('farmer_crop_id', 'Nomor panen petani hanya dipakai pada barang masuk dari petani.');
            }

            return ['farmer_crop_id' => null, 'harvest_number' => null];
        }
        if ($id !== null && $id !== '' && (! is_scalar($id) || ! filter_var($id, FILTER_VALIDATE_INT) || (int) $id < 1)) {
            $fail('farmer_crop_id', 'Tautan rangkaian panen tidak valid. Muat ulang formulir.');
        }
        $crop = $id ? FarmerCrop::lockForUpdate()->find((int) $id) : $this->current((int) $doc->party_id, $grade->product_id);
        if (($id && ! $crop) || ($crop && ((int) $crop->party_id !== (int) $doc->party_id || (int) $crop->product_id !== (int) $grade->product_id))) {
            $fail('farmer_crop_id', 'Rangkaian panen harus sesuai dengan petani dan sayur yang diterima.');
        }
        if ($crop && ! in_array($crop->status, self::ACTIVE, true)) {
            $fail('farmer_crop_id', 'Panen ini sudah selesai. Muat ulang formulir untuk memulai rangkaian berikutnya.');
        }
        if ($crop?->planted_on && $doc->operational_date->lt($crop->planted_on)) {
            $fail('farmer_crop_id', 'Tanggal barang masuk tidak boleh sebelum tanggal tanam pada arsip.');
        }
        if (! $byDate && ! array_key_exists('harvest_number', $row)) {
            $number = $crop ? $this->nextHarvest($crop->id) : 1;
        }
        if (! $byDate && (! is_scalar($number) || ! filter_var($number, FILTER_VALIDATE_INT) || (int) $number < 1 || (int) $number > 65535)) {
            $fail('harvest_number', 'Isi nomor panen dari 1 sampai 65535.');
        }
        if (! $crop) {
            $crop = FarmerCrop::create([
                'party_id' => $doc->party_id, 'product_id' => $grade->product_id,
                'name' => 'Panen mulai '.$doc->operational_date->format('d/m/Y'),
                'first_harvest_on' => $doc->operational_date->toDateString(), 'status' => 'harvesting',
            ]);
            app(Warehouse::class)->audit($doc->user_id, 'farmer_harvest.open', 'farmer_crop', $crop->id, null, $crop->toArray());
        }

        return ['farmer_crop_id' => $crop->id, 'harvest_number' => $byDate ? null : (int) $number];
    }

    public function progress(string $asOf): array
    {
        $rows = $this->received(through: $asOf)->join('farmer_crops as c', 'c.id', '=', 'i.farmer_crop_id')
            ->where('d.operational_date', '>=', Carbon::parse($asOf)->subYears(3)->toDateString())
            ->selectRaw('c.id, c.product_id, c.party_id, c.status, c.finished_on, i.harvest_number, SUM(i.quantity) as quantity')
            ->groupBy('c.id', 'c.product_id', 'c.party_id', 'c.status', 'c.finished_on', 'i.harvest_number')
            ->orderBy('i.harvest_number')->get()->groupBy('id');
        $result = [];
        $recent = Carbon::parse($asOf)->subDays(29)->toDateString();
        foreach ($rows as $picks) {
            $last = $picks->last();
            $id = $last->product_id;
            $result[$id] ??= ['active_count' => 0, 'farmer_ids' => [], 'mean_pick' => 0.0,
                'last_pick_kg' => 0.0, 'previous_pick_kg' => 0.0, 'completed_count' => 0];
            if ($last->finished_on && $last->finished_on <= $asOf) {
                if ($last->status === 'finished' && $last->finished_on >= $recent) {
                    $result[$id]['completed_count']++;
                }

                continue;
            }
            if (! in_array($last->status, self::ACTIVE, true) && ! $last->finished_on) {
                continue;
            }
            $result[$id]['active_count']++;
            $result[$id]['farmer_ids'][] = $last->party_id;
            $result[$id]['mean_pick'] += (float) $last->harvest_number;
            if ($picks->count() > 1) {
                $result[$id]['last_pick_kg'] += (float) $last->quantity;
                $result[$id]['previous_pick_kg'] += (float) $picks[$picks->count() - 2]->quantity;
            }
        }
        foreach ($result as &$row) {
            $row['mean_pick'] = $row['active_count'] ? $row['mean_pick'] / $row['active_count'] : 0.0;
            $row['farmer_count'] = count(array_unique($row['farmer_ids']));
            $row['pick_change_pct'] = $row['previous_pick_kg'] > 0 ? round(($row['last_pick_kg'] / $row['previous_pick_kg'] - 1) * 100, 1) : null;
            unset($row['farmer_ids']);
        }

        return $result;
    }

    public function supply(string $asOf, int $horizon): array
    {
        $end = Carbon::parse($asOf)->addDays($horizon);
        $result = [];
        $profiles = $this->harvestProfiles($asOf);
        $crops = FarmerCrop::whereNotNull('planted_on')->whereIn('status', self::ACTIVE)->where('first_harvest_on', '<', $end->copy()->addDay()->toDateString())->get();
        $delivered = $this->received(through: $asOf)->whereNotNull('i.farmer_crop_id')
            ->selectRaw('i.farmer_crop_id, i.harvest_number, SUM(i.quantity) as quantity')
            ->groupBy('i.farmer_crop_id', 'i.harvest_number')->get()->groupBy('farmer_crop_id');
        foreach ($crops as $crop) {
            $picks = $delivered->get($crop->id, collect());
            $lastPick = (int) $picks->max('harvest_number');
            $remainingPicks = max(0, $crop->expected_harvests - $lastPick);
            $received = (float) $picks->sum('quantity');
            $expected = $crop->expected_kg !== null ? max(0, (float) $crop->expected_kg - $received)
                : ($lastPick > 0 ? $received / $picks->count() * $remainingPicks : null);
            $id = $crop->product_id;
            $result[$id] ??= ['expected_kg' => 0.0, 'area_m2' => 0.0, 'crop_count' => 0, 'farmer_ids' => [], 'unknown_yield' => 0, 'overdue_picks' => 0, 'conditions' => [], 'locations' => [], 'profile_cycles' => 0];
            $result[$id]['crop_count']++;
            $result[$id]['area_m2'] += (float) $crop->area_m2;
            $result[$id]['farmer_ids'][] = $crop->party_id;
            $result[$id]['conditions'][] = $crop->condition;
            $result[$id]['locations'][] = $crop->location;
            if ($expected === null) {
                $result[$id]['unknown_yield']++;

                continue;
            }
            if ($remainingPicks === 0) {
                continue;
            }
            $profile = $profiles[$id][$crop->expected_harvests] ?? ['weights' => [], 'cycles' => 0];
            $result[$id]['profile_cycles'] = max($result[$id]['profile_cycles'], $profile['cycles']);
            $weights = [];
            for ($pick = $lastPick + 1; $pick <= $crop->expected_harvests; $pick++) {
                $weights[$pick] = $profile['weights'][$pick] ?? 1 / $crop->expected_harvests;
            }
            $weightTotal = array_sum($weights);
            for ($pick = $lastPick + 1; $pick <= $crop->expected_harvests; $pick++) {
                $date = $crop->first_harvest_on->copy()->addDays(($pick - 1) * $crop->harvest_interval_days);
                if ($date->gt($crop->last_harvest_on) || $date->gt($end)) {
                    continue;
                }
                if ($date->toDateString() <= $asOf) {
                    $result[$id]['overdue_picks']++;

                    continue;
                }
                $result[$id]['expected_kg'] += $expected * $weights[$pick] / $weightTotal;
            }
        }
        foreach ($result as &$row) {
            $row['farmer_count'] = count(array_unique($row['farmer_ids']));
            unset($row['farmer_ids']);
        }

        return $result;
    }

    private function harvestProfiles(string $asOf): array
    {
        $rows = $this->received(through: $asOf)->join('farmer_crops as c', 'c.id', '=', 'i.farmer_crop_id')
            ->where('c.status', 'finished')->where('c.finished_on', '<', Carbon::parse($asOf)->addDay()->toDateString())
            ->selectRaw('c.product_id, c.id as crop_id, i.harvest_number, SUM(i.quantity) as quantity')
            ->groupBy('c.product_id', 'c.id', 'i.harvest_number')->get()->groupBy('crop_id');
        $profiles = [];
        foreach ($rows as $picks) {
            $count = (int) $picks->max('harvest_number');
            if ($picks->count() !== $count || $count < 1 || (float) $picks->sum('quantity') <= 0) {
                continue;
            }
            $product = $picks->first()->product_id;
            $profiles[$product][$count] ??= ['weights' => [], 'cycles' => 0];
            $profiles[$product][$count]['cycles']++;
            $total = (float) $picks->sum('quantity');
            foreach ($picks as $pick) {
                $profiles[$product][$count]['weights'][$pick->harvest_number] =
                    ($profiles[$product][$count]['weights'][$pick->harvest_number] ?? 0) + (float) $pick->quantity / $total;
            }
        }
        foreach ($profiles as &$counts) {
            foreach ($counts as &$profile) {
                $profile['weights'] = array_map(fn ($weight) => $weight / $profile['cycles'], $profile['weights']);
            }
        }

        return $profiles;
    }
}
