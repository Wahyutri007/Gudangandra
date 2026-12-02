<x-layout title="Rincian saldo">
    <x-page-header :title="$party->name" :description="config('warehouse.party_types.'.$party->type).' · '.$party->phone">
        @can('manage')<a class="btn secondary" href="{{ route('master.index', ['farmer'=>'farmers','customer'=>'customers','vendor'=>'vendors','employee'=>'employees'][$party->type]) }}">Daftar {{ mb_strtolower(config('warehouse.party_types.'.$party->type)) }}</a>@endcan
    </x-page-header>
    @if($party->address)<p class="muted">{{ $party->address }}</p>@endif
    @if($party->type==='farmer')<div class="row gap"><a class="btn secondary small" href="{{ route('crops.index',['party'=>$party->id]) }}">Riwayat pasokan & panen</a></div>@endif
    <x-filters :f="$f"/>
    <p class="small muted">Saldo sampai {{ \Carbon\Carbon::parse($f['to'])->format('d/m/Y') }}. Riwayat mengikuti rentang tanggal yang dipilih.</p>
    <div class="summary-grid gap">
        @if($party->type==='farmer')
            <x-stat label="Harus dibayar ke petani" :value="'Rp '.number_format(abs((float)$balances['AP_FARMER']),2,',','.')" note="Hak petani dari sayur masuk, setelah pembayaran dan potongan yang disepakati."/>
            <x-stat label="Utang petani ke gudang" :value="'Rp '.number_format((float)$balances['AR_FARMER'],2,',','.')" note="Kasbon, pupuk, dan saldo awal, setelah pelunasan. Tidak dipotong otomatis dari hak petani."/>
        @elseif($party->type==='employee')
            <x-stat label="Gaji belum diambil" :value="'Rp '.number_format(abs((float)$balances['AP_PAYROLL']),2,',','.')" note="Gaji yang sudah dicatat dan masih menjadi hak karyawan."/>
            <x-stat label="Sisa kasbon karyawan" :value="'Rp '.number_format((float)$balances['AR_EMPLOYEE'],2,',','.')" note="Terpisah dari gaji. Dipotong hanya jika disepakati."/>
        @else
            @foreach(['AR_CUSTOMER'=>'Tagihan ke toke','AP_VENDOR'=>'Harus dibayar ke toko','AR_EMPLOYEE'=>'Kasbon karyawan','AP_PAYROLL'=>'Gaji belum dibayar'] as $code=>$label)
                @if(bccomp($balances[$code],'0',2)!==0)<x-stat :label="$label" :value="'Rp '.number_format(abs((float)$balances[$code]),2,',','.')"/>@endif
            @endforeach
        @endif
    </div>
    @php($actions=match($party->type){'farmer'=>['farmer_payment'=>'Bayar hasil panen','advance'=>'Catat kasbon petani','fertilizer'=>'Catat kasbon pupuk','farmer_repayment'=>'Terima pelunasan'],'customer'=>['customer_receipt'=>'Terima pembayaran / potongan'],'employee'=>['payroll'=>'Catat gaji','payroll_payment'=>'Ambil gaji tersimpan','employee_advance'=>'Catat kasbon'],default=>['vendor_payment'=>'Bayar toko']})
    <div class="row gap">@if(in_array($party->type,['farmer','customer']))<a class="btn secondary" wire:navigate href="{{ route('parties.whatsapp',['party'=>$party->id,'from'=>$f['from'],'to'=>$f['to']]) }}">Siapkan pesan WhatsApp</a>@endif @foreach($actions as $type=>$text)@can('transact',$type)<a class="btn secondary" href="{{ route('transactions.create',['type'=>$type,'party'=>$party->id]) }}">{{ $text }}</a>@endcan @endforeach</div>
    <section class="card gap">
        <h2>{{ match($party->type) { 'farmer'=>'Rincian hasil panen yang belum dibayar', 'employee'=>'Rincian gaji yang belum diambil', default=>'Nota belum lunas' } }}</h2>
        @forelse($invoices as $invoice)
            <div class="total-row"><div><a class="positive" href="{{ route('documents.show',$invoice) }}">{{ $invoice->number }}</a><p class="small muted">{{ $invoice->operational_date->format('d/m/Y') }} · {{ config('warehouse.types.'.$invoice->type) }}</p></div><strong>@rupiah($invoiceAmounts[$invoice->id] ?? $ledger->outstanding($invoice))</strong></div>
        @empty<p class="muted gap">Tidak ada nota belum lunas.</p>@endforelse
    </section>
    <section class="card flush gap">
        <div class="card-header"><div><h2>Asal saldo & riwayat transaksi</h2><p class="small muted">Buka nomor nota untuk melihat barang, berat, pembayaran, dan jejak pembukuannya.</p></div></div>
        <div class="table-wrap"><table class="responsive-table"><thead><tr><th>Nota / tanggal</th><th>Saldo yang berubah</th><th>Keperluan / alasan</th><th class="numeric">Bertambah</th><th class="numeric">Berkurang</th></tr></thead><tbody>
            @forelse($lines as $line)
                @php($payable=str_starts_with($line->account_code,'AP_'))
                <tr><td><a class="positive" href="{{ route('documents.show',$line->document_id) }}">{{ $line->number }}</a><p class="muted small">{{ $line->operational_date }}</p><p class="small">{{ config('warehouse.types.'.$line->type) }}</p></td><td data-label="Saldo yang berubah">{{ match($line->account_code){'AP_FARMER'=>'Hak petani','AR_FARMER'=>'Utang petani',default=>$line->name} }}</td><td data-label="Keperluan / alasan" class="party-purpose">@if($line->purpose)<strong>{{ $line->purpose }}</strong><br>@endif{{ $line->notes ?: (in_array($line->type,['advance','fertilizer','employee_advance'])?'Keperluan tidak diisi':'—') }}</td><td class="numeric" data-label="Bertambah">@rupiah($payable?$line->credit:$line->debit)</td><td class="numeric" data-label="Berkurang">@rupiah($payable?$line->debit:$line->credit)</td></tr>
            @empty<tr><td colspan="5"><x-empty title="Belum ada transaksi pada rentang ini" description="Perluas tanggal untuk melihat riwayat sebelumnya."/></td></tr>@endforelse
        </tbody></table></div><div class="pagination">{{ $lines->links() }}</div>
    </section>
</x-layout>
