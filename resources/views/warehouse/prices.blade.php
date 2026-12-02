<x-layout title="Harga sayur">
    <x-page-header title="Harga sayur" description="Harga beli dan jual per grade berlaku sampai Anda mengubahnya."/>
    <x-master-tabs kind="prices"/>
    <livewire:daily-price-settings :date="$priceDate" :standalone="true"/>
    <details class="card gap"><summary>Riwayat perubahan harga umum</summary>
        @if($rows->isEmpty())<p class="muted gap">Belum ada riwayat harga umum.</p>@else
        <div class="table-wrap gap"><table class="responsive-table"><thead><tr><th>Tanggal</th><th>Sayur / kualitas</th><th>Jenis</th><th class="numeric">Harga / kg</th><th>Catatan</th></tr></thead><tbody>
            @foreach($rows as $row)<tr><td>{{ \Carbon\Carbon::parse($row->effective_date)->format('d/m/Y') }}</td><td data-label="Sayur / kualitas">{{ $options['product_grade_id'][$row->product_grade_id] ?? 'Sayur nonaktif' }}</td><td data-label="Jenis">{{ $row->side==='buy'?'Beli':'Jual' }}</td><td data-label="Harga / kg" class="numeric">@rupiah($row->price)</td><td data-label="Catatan">{{ $row->reason }}</td></tr>@endforeach
        </tbody></table></div><div class="pagination">{{ $rows->links() }}</div>@endif
    </details>
</x-layout>
