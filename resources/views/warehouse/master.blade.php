@php
    $masterTitle = $kind === 'farmers' ? 'Data petani' : $title;
    $entity = $kind === 'farmers' ? 'petani' : 'data';
    $formFields = $kind === 'farmers' ? ['name' => 'Nama petani', 'phone' => 'Nomor telepon', 'address' => 'Alamat'] : $fields;
@endphp
<x-layout :title="$masterTitle">
    <x-slot:mobileActions><a class="mobile-add-action" href="#master-editor" aria-label="{{ $editing ? 'Edit '.$entity : 'Tambah '.$entity }}"><x-icon name="plus"/><span>{{ $editing ? 'Edit' : 'Tambah' }}</span></a></x-slot:mobileActions>
    <x-page-header :title="$masterTitle" description="Data yang sudah dipakai tetap tersimpan. Nonaktifkan data yang tidak digunakan.">
        <a class="btn master-add" href="#master-editor"><x-icon name="plus"/> {{ $editing ? 'Edit '.$entity : 'Tambah '.$entity }}</a>
    </x-page-header>
    <x-master-tabs :kind="$kind"/>
    <div @class(['form-layout master-layout', 'is-editing' => $editing])>
        <section class="card flush master-list" aria-label="Daftar {{ mb_strtolower($title) }}">
            <form method="GET" class="catalog-toolbar master-search" role="search">
                <label class="field grow">Cari {{ mb_strtolower($title) }}<input type="search" name="q" value="{{ request('q') }}" placeholder="Nama atau telepon" maxlength="100"></label>
                <button class="btn secondary">Cari</button>
            </form>
            @if($rows->isEmpty())
                <x-empty :title="request('q') ? 'Tidak ada data yang cocok' : 'Data belum diisi'" :description="request('q') ? 'Ubah pencarian untuk melihat data lain.' : 'Tambahkan data melalui formulir di halaman ini.'"/>
            @elseif($kind === 'farmers')
                @include('warehouse.partials.farmer-directory')
            @else
                <div class="table-wrap">
                    <table class="responsive-table master-table">
                        <thead><tr>
                            @foreach($fields as $key => $label) @if($key !== 'password')<th>{{ $label }}</th>@endif @endforeach
                            @if($kind === 'farmers')<th class="numeric">Harus dibayar ke petani</th><th class="numeric">Utang petani ke gudang</th>
                            @elseif($kind === 'customers')<th class="numeric">Tagihan ke toke</th>
                            @elseif($kind === 'employees')<th class="numeric">Gaji belum diambil</th><th class="numeric">Sisa kasbon</th>@endif
                            <th>Status / tindakan</th>
                        </tr></thead>
                        <tbody>
                        @foreach($rows as $row)
                            <tr>
                                @foreach($fields as $key => $label)
                                    @if($key !== 'password')<td data-label="{{ $label }}" @class(['master-name' => $key === 'name'])>{{ $options[$key][$row->$key] ?? $row->$key ?? '—' }}</td>@endif
                                @endforeach
                                @if($kind === 'farmers')
                                    <td data-label="Harus dibayar ke petani" class="numeric"><span class="money">@rupiah($partyBalances[$row->id]['AP_FARMER'] ?? 0)</span></td>
                                    <td data-label="Utang petani ke gudang" class="numeric"><span class="money">@rupiah($partyBalances[$row->id]['AR_FARMER'] ?? 0)</span></td>
                                @elseif($kind === 'customers')
                                    <td data-label="Tagihan ke toke" class="numeric"><span class="money">@rupiah($partyBalances[$row->id]['AR_CUSTOMER'] ?? 0)</span></td>
                                @elseif($kind === 'employees')
                                    <td data-label="Gaji belum diambil" class="numeric"><span class="money">@rupiah($partyBalances[$row->id]['AP_PAYROLL'] ?? 0)</span></td>
                                    <td data-label="Sisa kasbon" class="numeric"><span class="money">@rupiah($partyBalances[$row->id]['AR_EMPLOYEE'] ?? 0)</span></td>
                                @endif
                                <td class="master-row-actions"><div class="row">
                                    @if($kind !== 'prices')
                                        <span @class(['badge', 'neutral' => !$row->active])>{{ $row->active ? 'Aktif' : 'Nonaktif' }}</span>
                                        <a class="btn secondary small" href="{{ route('master.edit', [$kind, $row->id]) }}">Edit</a>
                                        <form method="POST" action="{{ route('master.toggle', [$kind, $row->id]) }}">@csrf<button class="btn ghost small">{{ $row->active ? 'Nonaktifkan' : 'Aktifkan' }}</button></form>
                                    @endif
                                    @if(in_array($kind, ['farmers', 'customers', 'vendors', 'employees']) && auth()->user()->can('reports'))
                                        <a class="btn secondary small" href="{{ route('parties.show', $row->id) }}">Lihat rincian</a>
                                        @if($kind === 'employees' && $row->active)
                                            <a class="btn secondary small" href="{{ route('transactions.create', ['type' => 'payroll', 'party' => $row->id]) }}">Catat gaji</a>
                                            <a class="btn secondary small" href="{{ route('transactions.create', ['type' => 'payroll_payment', 'party' => $row->id]) }}">Ambil gaji</a>
                                        @endif
                                        @if(in_array($kind, ['farmers', 'customers']))<a class="btn secondary small" wire:navigate href="{{ route('parties.whatsapp', $row->id) }}">Siapkan pesan WhatsApp</a>@endif
                                    @endif
                                </div></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <div class="pagination">{{ $rows->links() }}</div>
        </section>
        <aside class="card master-editor" id="master-editor" tabindex="-1" aria-labelledby="master-editor-title">
            <h2 id="master-editor-title">{{ $editing ? 'Edit '.$entity : 'Tambah '.$entity }}</h2>
            <form method="POST" action="{{ route('master.save', array_filter([$kind, $editing?->id])) }}" class="stack gap" aria-label="{{ $editing ? 'Edit '.$entity : 'Tambah '.$entity }}">
                @csrf
                @foreach($formFields as $key => $label)
                    <label class="field">{{ $label }}
                        @if(isset($options[$key]))
                            <select name="{{ $key }}" @error($key) aria-invalid="true" @enderror><option value="">Pilih {{ $label }}</option>@foreach($options[$key] as $value => $text)<option value="{{ $value }}" @selected(old($key, $editing?->$key) == $value)>{{ $text }}</option>@endforeach</select>
                        @elseif($key === 'address')
                            <textarea name="{{ $key }}" rows="3" maxlength="1000" autocomplete="street-address" @error($key) aria-invalid="true" @enderror>{{ old($key, $editing?->$key) }}</textarea>
                        @else
                            <input name="{{ $key }}" type="{{ match(true) { $key === 'password' => 'password', $key === 'phone' => 'tel', str_contains($key, 'date') || str_ends_with($key, '_on') => 'date', $key === 'email' => 'email', default => 'text' } }}"
                                value="{{ $key === 'password' ? '' : old($key, $editing?->$key ?? match($key) { 'unit' => 'kg', 'aging_days' => '3', 'effective_date', 'started_on' => today()->toDateString(), default => '' }) }}"
                                @if($key === 'name') required maxlength="150" @endif
                                @if($key === 'phone') autocomplete="tel" maxlength="50" placeholder="Opsional" @endif
                                @if(in_array($key, ['price', 'aging_days'])) inputmode="decimal" @endif
                                @if($key === 'password') autocomplete="new-password" @endif
                                @error($key) aria-invalid="true" @enderror>
                        @endif
                        @error($key)<span class="field-error">{{ $message }}</span>@enderror
                    </label>
                @endforeach
                <div class="master-form-actions">
                    <button class="btn">{{ $editing ? 'Simpan perubahan' : 'Tambah '.$entity }}</button>
                    @if($editing)<a class="btn secondary" href="{{ route('master.index', $kind) }}">Batal edit</a>@endif
                </div>
            </form>
        </aside>
    </div>
</x-layout>
