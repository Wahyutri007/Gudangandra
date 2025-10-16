@extends('layouts.app')

@section('content')
<div class="container">
  <h3 class="mb-3 text-success fw-bold">🧾 Tambah Barang Masuk Harian</h3>

  <form action="{{ route('barang_masuk.store') }}" method="POST" id="formBarangMasuk">
    @csrf

    <!-- Supplier -->
    <div class="mb-3">
      <label class="form-label fw-semibold">Nama Supplier</label>
      <select name="supplier_id" class="form-select" required>
        <option value="">-- Pilih Supplier --</option>
        @foreach($suppliers as $supplier)
          <option value="{{ $supplier->id }}">{{ $supplier->nama_supplier }}</option>
        @endforeach
      </select>
    </div>

    <!-- Tanggal -->
    <div class="mb-3">
      <label class="form-label fw-semibold">Tanggal Masuk</label>
      <input type="date" name="tanggal_masuk" id="tanggalInput" 
             class="form-control" value="{{ date('Y-m-d') }}" required>
    </div>

    <hr>
    <h5 class="fw-bold text-secondary mb-3">📦 Daftar Barang</h5>

    <div id="items">
      <div class="row g-2 mb-2 item">
        <div class="col-md-3 col-6">
          <select name="items[0][nama_barang]" class="form-select nama-barang" required>
            <option value="">-- Pilih Barang --</option>
            @foreach($grades as $g)
              <option value="{{ $g->nama_barang }}" data-grade="{{ $g->grade }}" data-harga="{{ $g->harga_perkilo }}">
                {{ $g->nama_barang }} ({{ $g->grade }})
              </option>
            @endforeach
          </select>
        </div>
        <div class="col-md-2 col-6">
          <input type="text" name="items[0][grade]" class="form-control grade" placeholder="Grade" readonly>
        </div>
        <div class="col-md-2 col-6">
          <input type="number" step="0.01" name="items[0][jumlah_kilo]" class="form-control" placeholder="Kilo" required>
        </div>
        <div class="col-md-2 col-6">
          <input type="number" step="0.01" name="items[0][harga_perkilo]" class="form-control harga" placeholder="Harga/Kg" readonly required>
        </div>
        <div class="col-md-2 col-12 d-grid">
          <button type="button" class="btn btn-success add">+ Tambah</button>
        </div>
      </div>
    </div>

    <div class="mt-3">
      <button type="submit" class="btn btn-primary w-100 fw-bold py-2">💾 Simpan Data</button>
    </div>
  </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  let i = 1;
  let hargaData = [];

  // 🔹 Fungsi ambil harga berdasarkan tanggal
  async function updateHargaData(tanggal) {
    const res = await fetch(`/barang_masuk/harga-by-tanggal?tanggal=${tanggal}`);
    hargaData = await res.json();

    // Update semua dropdown barang
    document.querySelectorAll('.nama-barang').forEach(select => {
      select.innerHTML = `<option value="">-- Pilih Barang --</option>`;
      hargaData.forEach(d => {
        const opt = document.createElement('option');
        opt.value = d.nama_barang;
        opt.textContent = `${d.nama_barang} (${d.grade})`;
        opt.dataset.grade = d.grade;
        opt.dataset.harga = d.harga_perkilo;
        select.appendChild(opt);
      });
    });
  }

  // Saat tanggal berubah
  const tanggalInput = document.getElementById('tanggalInput');
  tanggalInput.addEventListener('change', async e => {
    await updateHargaData(e.target.value);
  });

  // Tambah / hapus baris barang
  document.querySelector('#items').addEventListener('click', e => {
    if (e.target.classList.contains('add')) {
      e.preventDefault();
      const itemsDiv = document.getElementById('items');
      const newItem = document.querySelector('.item').cloneNode(true);
      newItem.querySelectorAll('input, select').forEach(el => {
        el.value = '';
        const name = el.getAttribute('name').replace(/\d+/, i);
        el.setAttribute('name', name);
      });
      newItem.querySelector('.add').textContent = '🗑 Hapus';
      newItem.querySelector('.add').classList.replace('btn-success', 'btn-danger');
      newItem.querySelector('.add').classList.replace('add', 'remove');
      itemsDiv.appendChild(newItem);
      i++;
      updateHargaData(tanggalInput.value);
    }
    if (e.target.classList.contains('remove')) {
      e.preventDefault();
      e.target.closest('.item').remove();
    }
  });

  // Ketika pilih barang
  document.querySelector('#items').addEventListener('change', e => {
    if (e.target.classList.contains('nama-barang')) {
      const parent = e.target.closest('.item');
      const selected = e.target.selectedOptions[0];
      parent.querySelector('.grade').value = selected.dataset.grade || '';
      parent.querySelector('.harga').value = selected.dataset.harga || '';
    }
  });

  // Load awal
  updateHargaData(tanggalInput.value);
});
</script>

<style>
  @media (max-width: 768px) {
    .item .col-md-2, .item .col-md-3 {
      flex: 0 0 50%;
      max-width: 50%;
    }
  }
</style>
@endsection
