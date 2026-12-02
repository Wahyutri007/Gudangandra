<?php

namespace App\Http\Controllers;

use App\Models\Document;

use App\Models\Party;
use App\Models\Product;
use App\Services\Catalog;
use App\Models\ProductGrade;
use App\Models\User;
use App\Services\Ledger;
use App\Services\Reports;
use App\Services\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class MasterController extends Controller
{
    public static function definitions(): array
    {
        return [
            'farmers' => ['Petani', 'parties', ['name' => 'Nama', 'phone' => 'Telepon', 'address' => 'Alamat'], 'farmer'],
            'customers' => ['Pembeli', 'parties', ['name' => 'Nama', 'phone' => 'Telepon', 'address' => 'Alamat'], 'customer'],
            'vendors' => ['Toko pupuk', 'parties', ['name' => 'Nama', 'phone' => 'Telepon', 'address' => 'Alamat'], 'vendor'],
            'employees' => ['Karyawan', 'parties', ['name' => 'Nama', 'phone' => 'Telepon', 'address' => 'Alamat'], 'employee'],
            'products' => ['Jenis sayur', 'products', ['name' => 'Nama sayur', 'unit' => 'Satuan', 'aging_days' => 'Peringatan umur (hari)']],
            'grades' => ['Kualitas sayur', 'product_grades', ['product_id' => 'Sayur', 'name' => 'Nama kualitas']],
            'cash' => ['Kas dan rekening', 'cash_accounts', ['name' => 'Nama rekening', 'kind' => 'Jenis']],
            'farms' => ['Ladang sendiri', 'farms', ['name' => 'Nama ladang', 'location' => 'Lokasi']],
            'cycles' => ['Musim tanam', 'crop_cycles', ['farm_id' => 'Ladang', 'name' => 'Tanaman / musim', 'started_on' => 'Mulai tanam', 'ended_on' => 'Selesai (opsional)']],
            'categories' => ['Kategori', 'categories', ['type' => 'Digunakan untuk', 'name' => 'Nama kategori']],
            'prices' => ['Harga sayur', 'price_histories', ['product_grade_id' => 'Sayur dan kualitas', 'effective_date' => 'Tanggal', 'side' => 'Jenis harga', 'price' => 'Harga per kg', 'reason' => 'Alasan perubahan']],
            'users' => ['Pengguna', 'users', ['name' => 'Nama', 'email' => 'Email', 'role' => 'Peran', 'password' => 'Kata sandi baru (min. 12 karakter)']],
        ];
    }

    public function index(Request $r, string $kind, ?int $id = null)
    {
        if ($kind === 'cycles') {
            Gate::authorize('manage');
            return redirect()->route('master.index', 'farms');
        }
        abort_unless(isset(self::definitions()[$kind]), 404);
        if (in_array($kind, ['products', 'grades'], true)) {
            Gate::authorize('set-prices');
            abort_if($kind === 'prices' && $id !== null, 404);
            $r->validate(['q' => 'nullable|string|max:100']);
            return view('warehouse.product-workspace', [
                'productId' => $kind === 'products' ? $id : null,
                'gradeId' => $kind === 'grades' ? $id : null,
                'search' => $r->string('q')->toString(),
            ]);
        }
        if ($kind === 'prices') {
            Gate::authorize('set-prices');
        } else {
            Gate::authorize('manage');
        }
        [$title,$table,$fields] = self::definitions()[$kind];
        $type = self::definitions()[$kind][3] ?? null;
        $q = DB::table($table)->when($type, fn ($q) => $q->where('type', $type));
        $priceDate = today()->toDateString();
        if ($kind === 'prices') {
            $r->validate(['date' => 'nullable|date_format:Y-m-d|before_or_equal:today']);
            $priceDate = $r->input('date') ?: $priceDate;
            $q->whereNull('party_id');
        }
        if ($kind === 'users') {
            $q->select('id', 'name', 'email', 'role', 'active');
        }
        $r->validate(['q' => 'nullable|string|max:100']);
        if ($kind !== 'products' && $r->filled('q')) {
            $q->where(function ($query) use ($r, $type, $kind) {
                $query->where($kind === 'prices' ? 'reason' : 'name', 'like', '%'.$r->input('q').'%');
                if ($kind === 'prices') {
                    $query->orWhereExists(fn ($grades) => $grades->selectRaw('1')->from('product_grades as g')->join('products as p', 'p.id', '=', 'g.product_id')
                        ->whereColumn('g.id', 'price_histories.product_grade_id')->where(fn ($names) => $names->where('p.name', 'like', '%'.$r->input('q').'%')->orWhere('g.name', 'like', '%'.$r->input('q').'%')));
                }
                if ($type) $query->orWhere('phone', 'like', '%'.$r->input('q').'%');
            });
        }
        $rows = $kind === 'products'
            ? Product::with('grades')->when($r->filled('q'), fn ($q) => $q->where('name', 'like', '%'.$r->input('q').'%'))->orderBy('name')->paginate(24)->withQueryString()
            : (clone $q)->orderByDesc('id')->paginate(20)->withQueryString();
        $partyBalances = [];
        if (in_array($kind, ['farmers', 'customers', 'employees'], true)) {
            $balances = DB::table('journal_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
                ->whereIn('l.party_id', $rows->pluck('id'))->where('j.operational_date', '<=', today()->toDateString())
                ->whereIn('l.account_code', ['AP_FARMER', 'AR_FARMER', 'AR_CUSTOMER', 'AP_PAYROLL', 'AR_EMPLOYEE'])
                ->select('l.party_id', 'l.account_code')->selectRaw('ROUND(SUM(l.debit - l.credit), 2) as balance')->groupBy('l.party_id', 'l.account_code')->get();
            foreach ($balances as $balance) $partyBalances[$balance->party_id][$balance->account_code] = abs((float) $balance->balance);
        }
        $editing = $id ? (clone $q)->where('id', $id)->first() : null;
        if ($id) {
            abort_unless($editing && $kind !== 'prices', 404);
        }

        if ($kind === 'users') {
            $normalizeRole = static function ($row) {
                $row->role = match (true) {
                    in_array($row->role, User::ADMIN_ROLES, true) => 'admin',
                    in_array($row->role, User::CASHIER_ROLES, true) => 'cashier',
                    default => $row->role,
                };
                return $row;
            };
            $rows->through($normalizeRole);
            if ($editing) $normalizeRole($editing);
        }

        if ($kind === 'farms') {
            $plants = DB::table('farm_products as fp')->join('products as p', 'p.id', '=', 'fp.product_id')
                ->whereIn('fp.farm_id', $rows->pluck('id')->push($id)->filter())->select('fp.farm_id', 'p.id', 'p.name')->orderBy('p.name')->get()->groupBy('farm_id');
            $products = Product::where('active', true)->orWhereIn('id', ($plants[$id] ?? collect())->pluck('id'))->orderBy('name')->get();
            $periods = app(\App\Services\FarmPeriods::class)->history();
            $currentPeriods = $periods->whereNull('ended_on')->keyBy('farm_id');
            $editingPeriod = $id ? ($currentPeriods[$id] ?? null) : null;
            $canEditPlants = ! $id || ($editingPeriod ? $editingPeriod->plants === '' || ! app(\App\Services\FarmPeriods::class)->used($editingPeriod->id) : ! $periods->contains('farm_id', $id));
            return view('warehouse.farms', compact('rows', 'editing', 'plants', 'products', 'periods', 'currentPeriods', 'editingPeriod', 'canEditPlants'));
        }

        return view(match ($kind) { 'products' => 'warehouse.products', 'prices' => 'warehouse.prices', default => 'warehouse.master' }, compact('kind', 'title', 'fields', 'rows', 'editing', 'partyBalances', 'priceDate') + [
            'definitions' => self::definitions(), 'options' => $this->options(),
        ]);
    }

    public function prepareCatalog(Request $r, Catalog $catalog)
    {
        Gate::authorize('manage');
        $created = $catalog->prepare($r->user());
        return back()->with('success', 'Daftar sayur siap. '.$created['products'].' sayur dan '.$created['farmers'].' petani ditambahkan. Data yang sudah ada tetap tersimpan.');
    }

    public function image(Product $product)
    {
        abort_unless($product->image_path && Storage::disk('local')->exists($product->image_path), 404);
        return Storage::disk('local')->response($product->image_path, null, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function uploadImage(Request $r, Product $product)
    {
        Gate::authorize('manage');
        $r->validate(['image' => 'required|image|mimes:jpg,jpeg,png,webp|max:3072|dimensions:max_width=6000,max_height=6000']);
        $path = $r->file('image')->store('product-images', 'local');
        try {
            DB::transaction(function () use ($r, $product, $path) {
                $locked = Product::lockForUpdate()->findOrFail($product->id);
                $before = $locked->toArray();
                $locked->update(['image_path' => $path]);
                app(Warehouse::class)->audit($r->user()->id, 'product.image', 'products', $locked->id, $before, $locked->toArray());
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }
        return back()->with('success', 'Foto sayur berhasil diganti.');
    }

    public function save(Request $r, string $kind, ?int $id = null)
    {
        abort_if($kind === 'cycles', 410, 'Pilih ladang langsung pada biaya atau panen.');
        abort_unless(isset(self::definitions()[$kind]), 404);
        if ($kind === 'prices') {
            Gate::authorize('set-prices');
        } else {
            Gate::authorize('manage');
        }
        [$title,$table,$fields] = self::definitions()[$kind];
        $type = self::definitions()[$kind][3] ?? null;
        $rules = ['name' => 'required|string|max:150'];
        $rules = match ($kind) {
            'farmers','customers','vendors','employees' => $rules + ['phone' => 'nullable|string|max:30', 'address' => 'nullable|string|max:1000'],
            'products' => $rules + ['unit' => 'required|in:kg', 'aging_days' => 'required|integer|min:1|max:90'],
            'grades' => $rules + ['product_id' => 'required|integer|exists:products,id'],
            'cash' => $rules + ['kind' => 'required|in:cash,bank'],
            'farms' => $rules + ['location' => 'nullable|string|max:1000', 'started_on' => 'nullable|date_format:Y-m-d|before_or_equal:today', 'plants_present' => 'nullable|in:1', 'product_ids' => 'nullable|array|max:100', 'product_ids.*' => 'required|integer|distinct|exists:products,id'],
            'cycles' => $rules + ['farm_id' => 'required|integer|exists:farms,id', 'started_on' => 'required|date_format:Y-m-d', 'ended_on' => 'nullable|date_format:Y-m-d|after_or_equal:started_on'],
            'categories' => $rules + ['type' => 'required|in:expense,advance,farm_expense'],
            'users' => $rules + ['email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($id)], 'role' => 'required|in:admin,cashier', 'password' => ($id ? 'nullable' : 'required').'|string|min:12|max:128'],
            'prices' => ['product_grade_id' => 'required|integer|exists:product_grades,id', 'effective_date' => 'required|date_format:Y-m-d|before_or_equal:today', 'side' => 'required|in:buy,sell', 'party_id' => 'prohibited', 'price' => 'required|numeric|min:0|max:99999999999.99|decimal:0,2', 'reason' => 'required|string|max:500'],
        };
        if (in_array($kind, ['products', 'cash'], true)) {
            $rules['name'] = ['required', 'string', 'max:150', Rule::unique($table, 'name')->ignore($id)];
        }
        if ($kind === 'grades') {
            $rules['name'] = ['required', 'string', 'max:150', Rule::unique($table, 'name')->where('product_id', $r->input('product_id'))->ignore($id)];
        }
        if ($kind === 'categories') {
            $rules['name'] = ['required', 'string', 'max:150', Rule::unique($table, 'name')->where('type', $r->input('type'))->ignore($id)];
        }
        $data = $r->validate($rules);
        if ($kind === 'categories' && $data['type'] === 'farm_expense') {
            app(Warehouse::class)->require(! \App\Services\FarmCosts::isWage($data['name']), 'Upah dicatat melalui gaji karyawan, bukan kategori biaya ladang.');
        }
        DB::transaction(function () use ($r, $kind, $id, $type, $table, $data) {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            $productIds = $kind === 'farms' && (isset($data['plants_present']) || array_key_exists('product_ids', $data)) ? ($data['product_ids'] ?? []) : null;
            $startedOn = $data['started_on'] ?? today()->toDateString();
            if ($kind === 'farms') unset($data['started_on']);
            unset($data['plants_present'], $data['product_ids']);
            $before = $id ? (array) DB::table($table)->where('id', $id)->first() : null;
            if ($id) {
                abort_unless($before && (! $type || $before['type'] === $type) && $kind !== 'prices', 404);
            }
            if ($kind === 'users' && $id && in_array($before['role'], User::ADMIN_ROLES, true) && $data['role'] !== 'admin') {
                app(Warehouse::class)->require($id !== $r->user()->id && (! $before['active'] || User::admins()->where('active', true)->whereKeyNot($id)->exists()), 'Admin terakhir atau akun Anda sendiri tidak boleh diturunkan perannya.');
            }
            if ($kind === 'users') {
                if (! empty($data['password'])) {
                    $data['password'] = Hash::make($data['password']);
                } else {
                    unset($data['password']);
                }
            }
            if ($type) {
                $data['type'] = $type;
            }
            if ($kind === 'prices') {
                app(Warehouse::class)->openDate($data['effective_date']);
                app(Warehouse::class)->require(ProductGrade::whereKey($data['product_grade_id'])->where('active', true)->whereHas('product', fn ($query) => $query->where('active', true))->exists(), 'Pilih sayur dan kualitas yang masih aktif.');
                $data['party_id'] = null;
                $data['user_id'] = $r->user()->id;
            }
            $data['updated_at'] = now();
            if ($id) {
                DB::table($table)->where('id', $id)->update($data);
            } else {
                $data['created_at'] = now();
                $id = DB::table($table)->insertGetId($data);
            }
            if ($kind === 'products' && ! $before) {
                DB::table('product_grades')->insert(['product_id' => $id, 'name' => 'Utama', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
            if ($productIds !== null) {
                app(\App\Services\FarmPeriods::class)->updatePlants($r->user(), $id, $startedOn, $productIds);
                $data['product_ids'] = $productIds;
            }
            unset($before['password'],$before['remember_token'],$data['password']);
            app(Warehouse::class)->audit($r->user()->id, 'master.save', $table, $id, $before, $data, $data['reason'] ?? null);
        });

        if ($r->input('return_to')==='getting-started') {
            $next=app(\App\Services\GettingStarted::class)->summary()['next'];
            return redirect(route('getting-started').'#'.($next['key']??'siap'))->with('success',$title.' tersimpan. Lanjutkan langkah persiapan berikutnya.');
        }
        return redirect()->route('master.index', $kind)->with('success', $title.' tersimpan.');
    }

    public function toggle(Request $r, string $kind, int $id)
    {
        abort_if($kind === 'cycles', 410, 'Musim tidak lagi digunakan pada formulir ladang.');
        Gate::authorize('manage');
        abort_unless(isset(self::definitions()[$kind]) && $kind !== 'prices', 404);
        $table = self::definitions()[$kind][1];
        $type = self::definitions()[$kind][3] ?? null;
        DB::transaction(function () use ($r, $kind, $id, $table, $type) {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            $row = DB::table($table)->where('id', $id)->when($type, fn ($q) => $q->where('type', $type))->first();
            abort_unless($row, 404);
            if ($kind === 'users') {
                app(Warehouse::class)->require($id !== $r->user()->id && (! $row->active || ! in_array($row->role, User::ADMIN_ROLES, true) || User::admins()->where('active', true)->whereKeyNot($id)->exists()), 'Akun Anda sendiri atau admin terakhir tidak boleh dinonaktifkan.');
            }
            DB::table($table)->where('id', $id)->update(['active' => ! $row->active, 'updated_at' => now()]);
            app(Warehouse::class)->audit($r->user()->id, 'master.active', $table, $id, ['active' => $row->active], ['active' => ! $row->active]);
        });

        return back()->with('success', 'Status diperbarui; seluruh histori dipertahankan.');
    }

    private function options(): array
    {
        return ['product_id' => DB::table('products')->where('active', true)->pluck('name', 'id')->all(),
            'farm_id' => DB::table('farms')->where('active', true)->pluck('name', 'id')->all(),
            'party_id' => Party::where('type', 'customer')->where('active', true)->pluck('name', 'id')->all(),
            'product_grade_id' => ProductGrade::with('product')->get()->mapWithKeys(fn ($g) => [$g->id => $g->label])->all(),
            'side' => ['buy' => 'Harga beli', 'sell' => 'Harga jual'], 'role' => ['admin' => 'Admin', 'cashier' => 'Kasir'], 'kind' => ['cash' => 'Tunai', 'bank' => 'Bank'], 'type' => ['expense' => 'Biaya operasional', 'farm_expense' => 'Biaya ladang (selain upah)', 'advance' => 'Kasbon']];
    }

    public function party(Request $r, Party $party, Ledger $ledger, Reports $reports)
    {
        Gate::authorize('reports');
        $f = $reports->filters($r->query());
        $lines = DB::table('journal_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')->join('documents as d', 'd.id', '=', 'j.document_id')->join('ledger_accounts as a', 'a.code', '=', 'l.account_code')->leftJoin('categories as c', 'c.id', '=', 'd.category_id')->where('l.party_id', $party->id)->whereBetween('j.operational_date', [$f['from'], $f['to']])->select('l.*', 'd.id as document_id', 'd.number', 'd.type', 'd.notes', 'c.name as purpose', 'j.operational_date', 'a.name')->orderBy('j.operational_date')->orderBy('l.id')->paginate(30)->withQueryString();
        $balances = [];
        foreach (['AR_FARMER', 'AP_FARMER', 'AR_CUSTOMER', 'AP_VENDOR', 'AR_EMPLOYEE', 'AP_PAYROLL'] as $code) {
            $balances[$code] = $ledger->balance($code, $party->id, through: $f['to']);
        }
        $invoices = Document::where('status', 'final')->whereIn('type', ['purchase', 'sale', 'fertilizer', 'payroll', 'opening'])->where(fn ($q) => $q->where('party_id',$party->id)->orWhere('related_party_id',$party->id))->with('party')->orderBy('operational_date')->get()->filter(fn ($d) => bccomp($ledger->outstanding($d),'0',2) > 0);
        $invoiceAmounts = [];
        if (in_array($party->type, ['farmer', 'customer'], true)) {
            $collections = app(\App\Services\Collections::class);
            $invoices = $collections->invoices($party->type, $party->id, $f['to'])->get();
            foreach ($invoices as $invoice) $invoiceAmounts[$invoice->id] = $collections->due($invoice);
        }

        return view('warehouse.party',compact('party','f','lines','balances','invoices','ledger','invoiceAmounts'));
    }
}
