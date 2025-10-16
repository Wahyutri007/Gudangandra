<div class="modal-header">
  <h5 class="modal-title text-success fw-bold">🧾 Tambah Barang Masuk Harian</h5>
  <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
</div>

<form class="ajax-form" action="{{ route('barang_masuk.store') }}" method="POST" data-mode="create-bm" novalidate>
  @csrf
  <div class="modal-body">
    <div class="mb-3">
      <label class="form-label fw-semibold">Nama Supplier</label>
      <select name="supplier_id" class="form-select" required>
        <option value="">-- Pilih Supplier --</option>
        @foreach($suppliers as $supplier)
          <option value="{{ $supplier->id }}">{{ $supplier->nama_supplier }}</option>
        @endforeach
      </select>
      <div class="invalid-feedback"></div>
    </div>

    <div class="mb-3">
      <label class="form-label fw-semibold">Tanggal Masuk</label>
      <input type="date" id="tanggalInput" name="tanggal_masuk" class="form-control" value="{{ $defaultDate }}" required>
      <div class="invalid-feedback"></div>
    </div>

    <hr>
    <h6 class="fw-bold text-secondary mb-3">📦 Daftar Barang</h6>

    <div id="items" data-harga-url="{{ route('barang_masuk.harga') }}">
      <div class="row g-2 mb-2 item">
        <div class="col-md-5 col-12">
          <select name="items[0][nama_barang]" class="form-select nama-barang" required>
            <option value="">-- Pilih Barang / Grade --</option>
            @foreach($grades as $g)
              <option value="{{ $g->nama_barang }}|{{ $g->grade }}"
                      data-nama="{{ $g->nama_barang }}"
                      data-grade="{{ $g->grade }}"
                      data-harga="{{ $g->harga_perkilo }}">
                {{ $g->nama_barang }} ({{ $g->grade }}) — Rp {{ number_format($g->harga_perkilo,0,',','.') }}
              </option>
            @endforeach
          </select>
          <div class="invalid-feedback"></div>
        </div>
        <div class="col-md-2 col-6">
          <input type="text" name="items[0][grade]" class="form-control grade" placeholder="Grade" readonly required>
        </div>
        <div class="col-md-2 col-6">
          <input type="number" step="0.01" name="items[0][jumlah_kilo]" class="form-control" placeholder="Kilo" required>
        </div>
        <div class="col-md-2 col-6">
          <input type="number" step="0.01" name="items[0][harga_perkilo]" class="form-control harga" placeholder="Harga/Kg" readonly required>
        </div>
        <div class="col-md-1 col-6 d-grid">
          <button type="button" class="btn btn-success add">+</button>
        </div>
      </div>
    </div>
  </div>

  <div class="modal-footer">
    <button class="btn btn-primary w-100 fw-bold py-2">💾 Simpan Data</button>
  </div>
</form>

<script>
(() => {
  let i = 1;
  let hargaData = [];
  const itemsRoot    = document.getElementById('items');
  const hargaApiUrl  = itemsRoot.dataset.hargaUrl;
  const tanggalInput = document.getElementById('tanggalInput');

  function renderSelectOptions(select, keepValue=true) {
    const oldVal = keepValue ? select.value : '';
    select.innerHTML = `<option value="">-- Pilih Barang / Grade --</option>`;
    hargaData.forEach(d => {
      const opt = document.createElement('option');
      opt.value = `${d.nama_barang}|${d.grade}`;
      opt.textContent = `${d.nama_barang} (${d.grade}) — Rp ${new Intl.NumberFormat('id-ID').format(d.harga_perkilo)}`;
      opt.dataset.nama  = d.nama_barang;
      opt.dataset.grade = d.grade;
      opt.dataset.harga = d.harga_perkilo;
      select.appendChild(opt);
    });
    if (oldVal) { select.value = oldVal; select.dispatchEvent(new Event('change')); }
  }

  async function updateHargaData(tanggal) {
    if (!tanggal) return;
    const res = await fetch(`${hargaApiUrl}?tanggal=${encodeURIComponent(tanggal)}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' }});
    hargaData = await res.json();
    document.querySelectorAll('.nama-barang').forEach(sel => renderSelectOptions(sel));
  }

  tanggalInput.addEventListener('change', e => updateHargaData(e.target.value));

  itemsRoot.addEventListener('click', e => {
    if (e.target.classList.contains('add')) {
      e.preventDefault();
      const tpl = itemsRoot.querySelector('.item');
      const row = tpl.cloneNode(true);

      row.querySelectorAll('input, select').forEach(el => {
        el.value = '';
        el.setAttribute('name', el.getAttribute('name').replace(/\d+/, i));
      });

      const btn = row.querySelector('.add');
      btn.textContent = '🗑';
      btn.classList.replace('btn-success', 'btn-danger');
      btn.classList.replace('add', 'remove');

      itemsRoot.appendChild(row);
      i++;
      renderSelectOptions(row.querySelector('.nama-barang'), false);
    }
    if (e.target.classList.contains('remove')) {
      e.preventDefault();
      if (itemsRoot.querySelectorAll('.item').length > 1) e.target.closest('.item').remove();
    }
  });

  itemsRoot.addEventListener('change', e => {
    if (!e.target.classList.contains('nama-barang')) return;
    const opt    = e.target.selectedOptions[0];
    const parent = e.target.closest('.item');
    parent.querySelector('.grade').value = opt?.dataset?.grade || '';
    parent.querySelector('.harga').value = opt?.dataset?.harga || '';
  });

  updateHargaData(tanggalInput.value);
})();
</script>
