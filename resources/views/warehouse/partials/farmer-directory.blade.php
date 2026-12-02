<div class="party-directory">
    @foreach($rows as $row)
    <article class="party-record" aria-label="Petani {{ $row->name }}">
        <div class="party-record-heading">
            <span class="party-record-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($row->name, 0, 1)) }}</span>
            <div><h2>{{ $row->name }}</h2><p>{{ $row->phone ?: 'Telepon belum diisi' }}</p>@if($row->address)<p>{{ $row->address }}</p>@endif</div>
            @unless($row->active)<span class="badge neutral">Nonaktif</span>@endunless
        </div>
        <dl class="party-record-balances">
            <div><dt>Harus dibayar ke petani</dt><dd>@rupiah($partyBalances[$row->id]['AP_FARMER'] ?? 0)</dd></div>
            <div><dt>Utang petani ke gudang</dt><dd>@rupiah($partyBalances[$row->id]['AR_FARMER'] ?? 0)</dd></div>
        </dl>
        <div class="party-record-actions">
            <a class="btn secondary small" href="{{ route('master.edit', [$kind, $row->id]) }}">Edit</a>
            @can('reports')<a class="btn secondary small" href="{{ route('parties.show', $row->id) }}" aria-label="Lihat rincian {{ $row->name }}">Rincian</a>@endcan
            <details class="party-record-more">
                <summary class="btn ghost small" aria-label="Tindakan lain untuk {{ $row->name }}"><x-icon name="more"/></summary>
                <div>
                    <form method="POST" action="{{ route('master.toggle', [$kind, $row->id]) }}">@csrf<button class="text-action">{{ $row->active ? 'Nonaktifkan' : 'Aktifkan' }} petani</button></form>
                    @can('reports')<a class="text-action" wire:navigate href="{{ route('parties.whatsapp', $row->id) }}">Siapkan pesan WhatsApp</a>@endcan
                </div>
            </details>
        </div>
    </article>
    @endforeach
</div>
