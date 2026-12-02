<aside class="quick-people" data-testid="quick-people" aria-labelledby="quick-people-title">
    <div class="quick-panel-heading">
        <h2 id="quick-people-title">{{ $partyLabel }}</h2>
        <label class="field quick-date"><span>Tanggal transaksi</span><input type="date" wire:model.live="form.operational_date" max="{{ today()->toDateString() }}" @error('form.operational_date') aria-invalid="true" @enderror></label>
    </div>
    <div class="quick-people-body">
        @if($selectedParty)
            <div class="quick-selected"><span class="small muted">{{ $partyLabel }}</span><strong title="{{ $selectedParty->name }}">{{ $selectedParty->name }}</strong><button type="button" class="text-action" wire:click="clearParty" aria-label="Ganti nama" title="Ganti nama"><span class="party-change-label">Ganti nama</span><x-icon name="edit" class="party-change-icon"/></button></div>
        @else
            <label class="field"><span class="sr-only">Cari nama</span><input type="search" wire:model.live.debounce.200ms="partySearch" x-ref="peopleSearch" placeholder="Cari nama…" autocomplete="off" aria-describedby="entry-people-help"></label>
            <p class="quick-search-prompt small muted" id="entry-people-help">Ketik nama untuk mencari dan memilih {{ mb_strtolower($partyLabel) }}.</p>
            <div class="quick-person-list">
                @foreach($parties as $person)
                    <button type="button" class="quick-person" wire:click="chooseParty({{ $person->id }})" wire:key="quick-person-{{ $person->id }}"><span class="avatar" aria-hidden="true">{{ mb_substr($person->name,0,1) }}</span><span><strong>{{ $person->name }}</strong>@if($person->phone)<small>{{ $person->phone }}</small>@endif</span></button>
                @endforeach
            </div>
            @if($parties->isEmpty())<p class="quick-person-empty muted small">Nama belum ditemukan.@cannot('manage') Minta pemilik menambahkan namanya.@endcannot</p>@endif
            @can('manage')
                @if(trim($partySearch)!=='' && !$parties->contains(fn($person)=>mb_strtolower(trim($person->name))===mb_strtolower(trim($partySearch))))
                    <div class="quick-add-person">
                        <button type="button" class="btn secondary" wire:click="createParty" wire:loading.attr="disabled">Tambah & pilih nama</button>
                        <details><summary>Tambah telepon</summary><label class="field"><span class="sr-only">Telepon (opsional)</span><input wire:model="newPhone" inputmode="tel" autocomplete="tel" placeholder="Nomor telepon"></label></details>
                    </div>
                @endif
            @endcan
        @endif
    </div>
</aside>
