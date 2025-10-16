{{-- Partial: Edit Item --}}
<div class="modal-header">
  <h5 class="modal-title">Edit Item #{{ $item->id }} (BM #{{ $bm->id }})</h5>
  <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
</div>

<form class="ajax-form" method="POST" action="{{ route('barang_masuk.items.update', $item->id) }}" data-mode="edit">
  @csrf @method('PUT')
  <div class="modal-body">
    <div class="mb-2">
      <label class="form-label">Nama Barang</label>
      <select name="nama_barang" class="form-select" id="editNama" required>
        <option value="">— Pilih —</option>
        @foreach($grades as $g)
          <option value="{{ $g->nama_barang }}"
                  data-grade="{{ $g->grade }}"
                  data-harga="{{ $g->harga_perkilo }}"
                  @selected($g->nama_barang === $item->nama_barang && $g->grade === $item->grade)>
            {{ $g->nama_barang }} ({{ $g->grade }}) — Rp {{ number_format($g->harga_perkilo,0,',','.') }}
          </option>
        @endforeach
      </select>
      <div class="invalid-feedback"></div>
    </div>

    <div class="mb-2">
      <label class="form-label">Grade</label>
      <input name="grade" id="editGrade" class="form-control" value="{{ $item->grade }}" readonly required>
      <div class="invalid-feedback"></div>
    </div>

    <div class="mb-2">
      <label class="form-label">Jumlah Kilo</label>
      <input type="number" step="0.01" name="jumlah_kilo" value="{{ $item->jumlah_kilo }}" class="form-control" required>
      <div class="invalid-feedback"></div>
    </div>

    <div class="mb-2">
      <label class="form-label">Harga per Kg</label>
      <input type="number" step="0.01" name="harga_perkilo" id="editHarga" value="{{ $item->harga_perkilo }}" class="form-control" readonly required>
      <div class="invalid-feedback"></div>
    </div>
  </div>

  <div class="modal-footer">
    <button class="btn btn-success">Update</button>
  </div>
</form>

<script>
(() => {
  const nama = document.getElementById('editNama');
  const grade = document.getElementById('editGrade');
  const harga = document.getElementById('editHarga');
  nama?.addEventListener('change', () => {
    const opt = nama.selectedOptions[0];
    grade.value = opt?.dataset.grade || '';
    harga.value = opt?.dataset.harga || '';
  });
})();
</script>
