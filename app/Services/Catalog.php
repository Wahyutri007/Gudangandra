<?php

namespace App\Services;

use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class Catalog
{
    public const PRODUCTS = [
        'Tomat' => 'tomat', 'Lalap' => 'lalap', 'Terong hijau' => 'terong-hijau',
        'Terong ungu' => 'terong-ungu', 'Jagung' => 'jagung',
        'Kacang panjang' => 'kacang-panjang', 'Buncis' => 'buncis', 'Timun' => 'timun',
        'Cabai merah' => 'cabai', 'Wortel' => 'wortel', 'Kol' => 'kol', 'Sawi hijau' => 'sawi',
    ];

    public function prepare(?User $user = null): array
    {
        return DB::transaction(function () use ($user) {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            $created = ['products' => 0, 'farmers' => 0];
            $legacy = DB::table('barang_grades')->get();
            $names = collect(array_keys(self::PRODUCTS))->merge($legacy->pluck('nama_barang')->map(fn ($name) => trim($name)))->unique(fn ($name) => mb_strtolower($name));
            foreach ($names as $name) {
                if ($name === '') continue;
                $product = Product::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
                if (! $product) {
                    $product = Product::create(['name' => $name, 'unit' => 'kg', 'aging_days' => 3, 'active' => true]);
                    $created['products']++;
                    app(Warehouse::class)->audit($user?->id, 'catalog.prepare', 'products', $product->id, null, $product->toArray(), 'Daftar sayur yang diminta pemilik');
                }
                $grades = $legacy->filter(fn ($row) => mb_strtolower(trim($row->nama_barang)) === mb_strtolower($name))->pluck('grade')->map(fn ($grade) => trim($grade))->filter()->unique();
                if ($grades->isEmpty() && ! $product->grades()->exists()) $grades = collect(['Utama']);
                foreach ($grades as $grade) {
                    $product->grades()->firstOrCreate(['name' => $grade], ['active' => true]);
                }
            }
            foreach (DB::table('suppliers')->get() as $supplier) {
                if (Party::where('legacy_supplier_id', $supplier->id)->exists()) continue;
                $party = Party::where('type', 'farmer')->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($supplier->nama_supplier))])->first();
                if (! $party) {
                    $party = Party::create(['type' => 'farmer', 'name' => trim($supplier->nama_supplier), 'phone' => $supplier->kontak, 'address' => $supplier->alamat, 'active' => true, 'legacy_supplier_id' => $supplier->id]);
                    $created['farmers']++;
                    app(Warehouse::class)->audit($user?->id, 'catalog.import_farmer', 'parties', $party->id, null, $party->toArray(), 'Pemasok dari arsip supplier #'.$supplier->id);
                } else {
                    $party->update(['legacy_supplier_id' => $supplier->id]);
                }
            }

            return $created;
        });
    }
}
