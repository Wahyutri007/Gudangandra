@if($selectedParty)
<div class="selected-party"><span class="avatar">{{ mb_substr($selectedParty->name,0,1) }}</span><div class="grow"><strong>{{ $selectedParty->name }}</strong><p class="small muted">{{ $selectedParty->phone ?: ucfirst($partyLabel) }}</p></div><button type="button" class="btn secondary" wire:click="clearParty">Ganti nama</button></div>
<p class="wizard-tip"><x-icon name="check"/> Nama sudah dipilih. Klik <strong>Lanjut</strong> untuk melanjutkan.</p>
@else
<label class="field">Cari {{ $partyLabel }}<input type="search" wire:model.live.debounce.250ms="partySearch" placeholder="Ketik nama, lalu pilih di bawah" autocomplete="off"></label>
<p class="small muted gap">{{ $partySearch!=='' ? 'Klik nama yang sesuai di bawah.' : 'Pilih salah satu nama yang sudah terdaftar.' }}</p>
<div class="party-options">
@foreach($parties as $party)<button type="button" class="party-option" wire:click="chooseParty({{ $party->id }})" wire:key="party-{{ $party->id }}"><span class="avatar" aria-hidden="true">{{ mb_substr($party->name,0,1) }}</span><span>{{ $party->name }}</span><x-icon name="plus"/></button>@endforeach
</div>
@if($parties->isEmpty())<p class="muted gap">{{ $partySearch!=='' ? 'Nama belum ditemukan. Tambahkan nama baru di bawah.' : 'Belum ada nama. Ketik nama supplier atau pembeli untuk mendaftarkannya.' }}</p>@endif
@can('manage')
@if(trim($partySearch)!=='')<div class="quick-add"><h3>Tambah nama baru</h3><p>Daftarkan <strong>{{ $partySearch }}</strong> sebagai {{ $partyLabel }}.</p><div class="row"><label class="field grow">Telepon (boleh kosong)<input wire:model="newPhone" inputmode="tel" autocomplete="tel" placeholder="Contoh: 0812…"></label><button type="button" class="btn secondary" wire:click="createParty" wire:loading.attr="disabled">Tambah & pilih nama</button></div></div>
@else<p class="small muted gap">Supplier atau pembeli baru? Ketik namanya pada kolom pencarian, lalu pilih <strong>Tambah & pilih nama</strong>.</p>@endif
@else<p class="small muted gap">Jika namanya belum tersedia, minta pemilik mendaftarkannya terlebih dahulu.</p>@endcan
@endif
<details class="gap"><summary>Tanggal transaksi</summary><label class="field gap">Tanggal<input type="date" wire:model.live="form.operational_date" max="{{ today()->toDateString() }}"></label><p class="small muted">Secara otomatis memakai tanggal hari ini. Ubah jika diperlukan sebelum memilih sayur.</p></details>
