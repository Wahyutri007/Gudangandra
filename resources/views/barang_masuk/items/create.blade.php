{{-- Partial: Create Item --}}
<div class="modal-header">
  <h5 class="modal-title">
    Tambah Item (BM #{{ $bm->id }} — {{ \Carbon\Carbon::parse($bm->tanggal_masuk)->format('d M Y') }})
  </h5>
  <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
</div>

<form class="ajax-form" method="POST" action="{{ route('barang_masuk.items.store', $bm->id) }}" data-mode="create">
  @csrf
  <div class="modal-body">
    <div class="mb-2">
      <label class="form-label">Nama Barang</label>
      <select
        name="nama_barang"
        class="form-select"
        data-autofill="barang"     {{-- <— kunci event delegation --}}
        required
      >
        <option value="">— Pilih —</option>
        @foreach($grades as $g)
          <option
            value="{{ $g->nama_barang }}"
            data-grade="{{ $g->grade }}"
            data-harga="{{ $g->harga_perkilo }}"
          >
            {{ $g->nama_barang }} ({{ $g->grade }}) — Rp {{ number_format($g->harga_perkilo,0,',','.') }}
          </option>
        @endforeach
      </select>
      <div class="invalid-feedback"></div>
    </div>

    <div class="mb-2">
      <label class="form-label">Grade</label>
      <input name="grade" class="form-control" readonly required>
      <div class="invalid-feedback"></div>
    </div>

    <div class="mb-2">
      <label class="form-label">Jumlah Kilo</label>
      <input type="number" step="0.01" name="jumlah_kilo" class="form-control" required>
      <div class="invalid-feedback"></div>
    </div>

    <div class="mb-2">
      <label class="form-label">Harga per Kg</label>
      <input type="number" step="0.01" name="harga_perkilo" class="form-control" readonly required>
      <div class="invalid-feedback"></div>
    </div>
  </div>

  <div class="modal-footer">
    <button class="btn btn-primary">Simpan</button>
  </div>
</form>
