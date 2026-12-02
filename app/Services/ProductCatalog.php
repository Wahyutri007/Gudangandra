<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductGrade;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductCatalog
{
    public function save(User $user, ?int $id, array $input, array $original, ?UploadedFile $photo = null): Product
    {
        Gate::forUser($user)->authorize('set-prices');
        $input['details']['name'] = trim((string) ($input['details']['name'] ?? ''));
        foreach ($input['grades'] ?? [] as $index => $row) {
            $input['grades'][$index]['name'] = trim((string) ($row['name'] ?? ''));
        }
        $data = validator($input, [
            'date' => 'required|date_format:Y-m-d|before_or_equal:today',
            'customer_id' => 'prohibited',
            'details.name' => ['required', 'string', 'max:150', Rule::unique('products', 'name')->ignore($id)],
            'details.aging_days' => 'required|integer|min:1|max:90', 'details.active' => 'required|boolean',
            'grades' => 'required|array|min:1|max:50', 'grades.*' => 'array',
            'grades.*.id' => 'present|nullable|integer', 'grades.*.name' => 'required|string|max:150|distinct:ignore_case',
            'grades.*.active' => 'required|boolean', 'grades.*.buy' => 'nullable|string|max:20', 'grades.*.sell' => 'nullable|string|max:20',
        ])->validate();
        if ($photo) {
            Gate::forUser($user)->authorize('manage');
            validator(['photo' => $photo], ['photo' => 'image|mimes:jpg,jpeg,png,webp|max:3072|dimensions:max_width=6000,max_height=6000'])->validate();
        }
        $stored = null;
        try {
            if ($photo) $stored = $photo->store('product-images', 'local');
            return DB::transaction(function () use ($user, $id, $data, $original, $stored) {
                DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
                $product = $id ? Product::lockForUpdate()->findOrFail($id) : new Product;
                $details = ['name' => $data['details']['name'], 'aging_days' => (int) $data['details']['aging_days'], 'active' => (bool) $data['details']['active']];
                $metadataChanged = ! $product->exists || $details !== $this->details($product);
                if ($metadataChanged) {
                    Gate::forUser($user)->authorize('manage');
                }
                if ($product->exists && $metadataChanged && $this->details($product) !== ($original['details'] ?? [])) {
                    throw ValidationException::withMessages(['details.name' => 'Data sayur sudah berubah dari layar lain. Batalkan perubahan untuk memuat data terbaru.']);
                }
                $existing = $product->exists ? $product->grades()->get()->keyBy('id') : collect();
                $ids = collect($data['grades'])->pluck('id')->filter();
                if ($ids->unique()->count() !== $ids->count() || $ids->diff($existing->keys())->isNotEmpty()) {
                    throw ValidationException::withMessages(['grades' => 'Kualitas harus berasal dari sayur yang sedang dipilih.']);
                }
                foreach ($data['grades'] as $index => $row) {
                    $grade = $row['id'] ? $existing->get($row['id']) : null;
                    if (! $grade || $grade->name !== $row['name'] || (bool) $grade->active !== $row['active']) {
                        Gate::forUser($user)->authorize('manage');
                    }
                    validator($row, ['name' => [Rule::unique('product_grades', 'name')->where('product_id', $id ?? 0)->ignore($row['id'])]])->validate();
                    foreach (['buy', 'sell'] as $side) {
                        if (trim((string) ($row[$side] ?? '')) === '') continue;
                        try { Decimal::input($row[$side]); }
                        catch (ValidationException $error) { throw ValidationException::withMessages(['grades.'.$index.'.'.$side => 'Isi harga tanpa titik ribuan, misalnya 5000 atau 5000,50.']); }
                    }
                }
                $before = $product->exists ? $product->toArray() : null;
                $product->fill($details + ['unit' => 'kg']);
                if ($stored) {
                    $product->image_path = $stored;
                }
                if ($product->isDirty() || ! $product->exists) {
                    $product->save();
                    app(Warehouse::class)->audit($user->id, 'master.save', 'products', $product->id, $before, $product->toArray());
                }
                $prices = [];
                foreach ($data['grades'] as $index => $row) {
                    $grade = $row['id'] ? $existing->get($row['id']) : new ProductGrade(['product_id' => $product->id]);
                    $beforeGrade = $grade->exists ? $grade->toArray() : null;
                    $grade->fill(['name' => $row['name'], 'active' => $row['active']]);
                    if ($grade->isDirty() || ! $grade->exists) {
                        $grade->save();
                        app(Warehouse::class)->audit($user->id, 'master.save', 'product_grades', $grade->id, $beforeGrade, $grade->toArray());
                    }
                    $sides = ['buy' => $row['buy'] ?? '', 'sell' => $row['sell'] ?? ''];
                    if (! $product->active || ! $grade->active) {
                        foreach ($sides as $side => $value) {
                            if (trim((string) $value) === '') continue;
                            $previous = $original['prices'][$grade->id][$side] ?? '';
                            if ($previous === '' || Decimal::input($value) !== Decimal::input($previous)) {
                                throw ValidationException::withMessages(['grades.'.$index.'.'.$side => 'Aktifkan sayur dan kualitas sebelum mengubah harganya.']);
                            }
                        }
                        continue;
                    }
                    $changed = collect($sides)->contains(function ($value, $side) use ($original, $grade) {
                        if (trim((string) $value) === '') return false;
                        $previous = $original['prices'][$grade->id][$side] ?? '';
                        return $previous === '' || Decimal::input($value) !== Decimal::input($previous);
                    });
                    if ($changed) $prices[$grade->id] = $sides;
                }
                if ($prices) app(DailyPrices::class)->save($user, $data['date'], $prices, $original['prices'] ?? []);

                return $product->fresh();
            }, 3);
        } catch (\Throwable $error) {
            if ($stored) Storage::disk('local')->delete($stored);
            throw $error;
        }
    }

    public function details(Product $product): array
    {
        return ['name' => $product->name, 'aging_days' => (int) $product->aging_days, 'active' => (bool) $product->active];
    }
}
