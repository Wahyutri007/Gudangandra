@php
  $bmId = $bm->id;
@endphp

<div class="mb-3 border rounded p-2" id="card-bm-{{ $bmId }}">
  <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
    <div>
      <strong>Tanggal:</strong> {{ \Carbon\Carbon::parse($bm->tanggal_masuk)->format('d M Y') }}
      <span class="ms-3 text-muted">ID: {{ $bmId }}</span>
    </div>
    <div class="d-flex align-items-center gap-2">
      <form action="{{ route('barang_masuk.status', $bmId) }}" method="POST">
        @csrf @method('PUT')
        <button class="btn btn-sm {{ $bm->status == 'Lunas' ? 'btn-success' : 'btn-warning' }}">
          {{ $bm->status ?? 'Belum' }}
        </button>
      </form>

      <button class="btn btn-sm btn-primary btn-open-remote"
              data-url="{{ route('barang_masuk.items.create', $bmId) }}">
        + Item
      </button>

      <button class="btn btn-sm btn-outline-danger btn-delete-header"
              data-url="{{ route('barang_masuk.destroy', $bmId) }}"
              data-id="{{ $bmId }}">
        Hapus File
      </button>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table table-sm table-bordered align-middle bm-table">
      <thead class="table-light">
        <tr>
          <th>Nama Barang</th>
          <th>Grade</th>
          <th class="text-end">Kilo</th>
          <th class="text-end">Harga/Kg</th>
          <th class="text-end">Total</th>
          <th class="text-end" style="width:200px">Aksi</th>
        </tr>
      </thead>
      <tbody id="tbody-{{ $bmId }}">
        @foreach($bm->details as $d)
          <tr id="row-item-{{ $d->id }}">
            <td class="col-nama"  data-label="Nama Barang">{{ $d->nama_barang }}</td>
            <td class="col-grade" data-label="Grade">{{ $d->grade }}</td>
            <td class="col-kilo text-end"  data-label="Kilo">{{ number_format($d->jumlah_kilo, 2, ',', '.') }}</td>
            <td class="col-harga text-end" data-label="Harga/Kg">Rp {{ number_format($d->harga_perkilo, 0, ',', '.') }}</td>
            <td class="col-total text-end" data-label="Total">Rp {{ number_format($d->total_harga, 0, ',', '.') }}</td>
            <td class="text-end" data-label="Aksi">
              <div class="btn-group btn-group-sm">
                <button class="btn btn-success btn-open-remote"
                        data-url="{{ route('barang_masuk.items.edit', $d->id) }}">Edit</button>
                <button class="btn btn-danger btn-open-remote"
                        data-url="{{ route('barang_masuk.items.delete', $d->id) }}">Hapus</button>
              </div>
            </td>
          </tr>
        @endforeach
      </tbody>
      <tfoot>
        <tr>
          <td colspan="4" class="text-end"><strong>Subtotal</strong></td>
          <td class="text-end" id="subtotal-{{ $bmId }}"><strong>
            Rp {{ number_format($bm->details->sum('total_harga'), 0, ',', '.') }}
          </strong></td>
          <td></td>
        </tr>
      </tfoot>
    </table>
  </div>
</div>
