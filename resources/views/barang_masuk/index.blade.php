@extends('layouts.app')

@section('content')
<div class="container">

  {{-- Toolbar --}}
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
      <h3 class="mb-1">Data Barang Masuk</h3>
      <small class="text-muted">Kelola per supplier & tanggal</small>
    </div>

    <div class="d-flex gap-2">
      <form method="GET" action="{{ route('barang_masuk.index') }}" class="d-flex align-items-end gap-2">
        <div>
          <label class="form-label mb-1">Tanggal (opsional)</label>
          <input type="date" name="tanggal" value="{{ $filterDate }}" class="form-control">
        </div>
        <div>
          <label class="form-label mb-1">Supplier (opsional)</label>
          <select name="supplier_id" class="form-select">
            <option value="">— Semua —</option>
            @foreach($suppliers as $s)
              <option value="{{ $s->id }}" @selected(($filterSupplier ?? '')==$s->id)>{{ $s->nama_supplier }}</option>
            @endforeach
          </select>
        </div>
        <div class="pb-1 d-flex gap-2">
          <button class="btn btn-outline-secondary">Terapkan</button>
          <a href="{{ route('barang_masuk.index') }}" class="btn btn-outline-dark">Reset</a>
        </div>
      </form>

      {{-- CTA kecil +  --}}
      <button
        class="btn btn-primary btn-open-remote"
        data-url="{{ route('barang_masuk.create') }}"
        style="padding:.28rem .55rem;line-height:1;border-radius:.55rem;font-weight:700"
        title="Input Barang Masuk"
      >+</button>
    </div>
  </div>

  {{-- Harga Hari Ini --}}
  <h5 class="mb-2">📅 Harga Hari Ini ({{ now()->format('d M Y') }})</h5>
  <div class="table-responsive mb-4">
    <table class="table table-bordered align-middle grade-table">
      <thead class="table-light">
        <tr><th>Nama Barang</th><th>Grade</th><th>Harga/Kg</th></tr>
      </thead>
      <tbody>
        @forelse($hargaHariIni as $h)
          <tr>
            <td data-label="Nama Barang">{{ $h->nama_barang }}</td>
            <td data-label="Grade">{{ $h->grade }}</td>
            <td data-label="Harga/Kg">Rp {{ number_format($h->harga_perkilo ?? 0, 0, ',', '.') }}</td>
          </tr>
        @empty
          <tr><td colspan="3" class="text-center">Belum ada harga hari ini.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>

  {{-- Folder: Supplier -> Tanggal --}}
  @forelse($barangMasuk as $supplierName => $byDate)
    @php $slug = \Illuminate\Support\Str::slug($supplierName); @endphp
    <div class="card mb-3 shadow-sm">
      <div class="card-header d-flex justify-content-between align-items-center">
        <div>
          <span class="fw-bold">📁 {{ $supplierName }}</span>
          <small class="text-muted ms-2 supplier-count">{{ $byDate->flatten(1)->count() }} transaksi</small>
        </div>
        <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#supplier-{{ $slug }}">
          Buka / Tutup
        </button>
      </div>

      <div class="collapse" id="supplier-{{ $slug }}">
        <div class="accordion" id="acc-{{ $slug }}">
          @foreach($byDate as $tanggal => $koleksi)
            @php $panel = $slug.'-'.\Illuminate\Support\Str::slug($tanggal); @endphp
            <div class="accordion-item">
              <h2 class="accordion-header" id="h-{{ $panel }}">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#c-{{ $panel }}">
                  {{ \Carbon\Carbon::parse($tanggal)->translatedFormat('l, d M Y') }}
                  <span class="ms-2 text-muted date-count">({{ $koleksi->count() }} file)</span>
                </button>
              </h2>
              <div id="c-{{ $panel }}" class="accordion-collapse collapse" data-bs-parent="#acc-{{ $slug }}">
                <div class="accordion-body">
                  @foreach($koleksi as $bm)
                    @include('barang_masuk.partials.transaction_block', ['bm' => $bm])
                  @endforeach
                </div>
              </div>
            </div>
          @endforeach
        </div>
      </div>
    </div>
  @empty
    <div class="alert alert-info">Belum ada transaksi.</div>
  @endforelse
</div>

{{-- Modal host (konten lewat AJAX) --}}
<div class="modal fade" id="modalRemote" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content" id="modalRemoteContent"></div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<style>
@media (max-width: 576px){
  .grade-table thead,.bm-table thead{display:none}
  .grade-table tr,.bm-table tr{display:block;margin-bottom:.75rem;border:1px solid #e9ecef;border-radius:.5rem}
  .grade-table td,.bm-table td{display:flex;justify-content:space-between;gap:1rem;padding:.5rem .75rem;border:0;border-bottom:1px solid #f1f3f5}
  .grade-table td:last-child,.bm-table td:last-child{border-bottom:0}
  .grade-table td::before,.bm-table td::before{content:attr(data-label);font-weight:600;color:#6c757d}
  .bm-table .btn-group{margin-left:auto}
}
</style>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
  const fmt = (n, dec=0)=>new Intl.NumberFormat('id-ID',{minimumFractionDigits:dec,maximumFractionDigits:dec}).format(n);

  // ===== Helpers row =====
  const rowHtml = (item)=>`
    <tr id="row-item-${item.id}">
      <td class="col-nama"  data-label="Nama Barang">${item.nama_barang}</td>
      <td class="col-grade" data-label="Grade">${item.grade}</td>
      <td class="col-kilo text-end"  data-label="Kilo">${fmt(item.jumlah_kilo,2)}</td>
      <td class="col-harga text-end" data-label="Harga/Kg">Rp ${fmt(item.harga_perkilo)}</td>
      <td class="col-total text-end" data-label="Total">Rp ${fmt(item.total_harga)}</td>
      <td class="text-end" data-label="Aksi">
        <div class="btn-group btn-group-sm">
          <button class="btn btn-success btn-open-remote" data-url="{{ url('/barang_masuk/items') }}/${item.id}/edit">Edit</button>
          <button class="btn btn-danger btn-open-remote" data-url="{{ url('/barang_masuk/items') }}/${item.id}/delete">Hapus</button>
        </div>
      </td>
    </tr>
  `;
  const setSubtotal = (bmId, subtotal)=>{
    const el=document.getElementById(`subtotal-${bmId}`);
    if(el) el.innerHTML = `<strong>Rp ${fmt(subtotal)}</strong>`;
  };

  // ===== Modal Loader =====
  const modal = document.getElementById('modalRemote');
  const modalContent = document.getElementById('modalRemoteContent');

  async function openRemote(url){
    modalContent.innerHTML='<div class="p-4 text-center">Loading...</div>';
    const res = await apiFetch(url);
    modalContent.innerHTML = await res.text();
    new bootstrap.Modal(modal).show();
  }
  document.body.addEventListener('click',(e)=>{
    const btn = e.target.closest('.btn-open-remote');
    if(btn) openRemote(btn.dataset.url);
  });

  // ===== Autofill grade & harga di SEMUA modal =====
  modalContent.addEventListener('change',(e)=>{
    const sel = e.target.closest('select[name="nama_barang"]');
    if(!sel) return;
    const form = sel.closest('form');
    const opt  = sel.selectedOptions[0];
    const grade = form.querySelector('input[name="grade"]');
    const harga = form.querySelector('input[name="harga_perkilo"]');
    if(grade) grade.value = opt?.dataset.grade || '';
    if(harga) harga.value = opt?.dataset.harga || '';
  });
  modal.addEventListener('shown.bs.modal',()=>{
    modalContent.querySelectorAll('select[name="nama_barang"]').forEach(sel=>{
      if(sel.value) sel.dispatchEvent(new Event('change'));
    });
  });

  // ===== Submit semua modal =====
  document.body.addEventListener('submit', async (e)=>{
    const form = e.target;
    if(!form.classList.contains('ajax-form')) return;
    e.preventDefault();

    // Reset error
    form.querySelectorAll('.is-invalid').forEach(el=>el.classList.remove('is-invalid'));
    form.querySelectorAll('.invalid-feedback').forEach(el=>el.textContent='');

    // Khusus Create BM: rapikan rows & isi otomatis
    if(form.dataset.mode==='create-bm'){
      [...form.querySelectorAll('#items .item')].forEach(row=>{
        const sel   = row.querySelector('.nama-barang, select[name*="[nama_barang]"], select[name="nama_barang"]');
        const grade = row.querySelector('input[name*="[grade]"], input[name="grade"]');
        const harga = row.querySelector('input[name*="[harga_perkilo]"], input[name="harga_perkilo"]');
        const kilo  = row.querySelector('input[name*="[jumlah_kilo]"], input[name="jumlah_kilo"]');

        if(!sel?.value || !kilo?.value){ row.remove(); return; }

        const opt = sel.selectedOptions?.[0];
        if(opt){
          if(grade && !grade.value) grade.value = opt.dataset.grade || '';
          if(harga && !harga.value) harga.value = opt.dataset.harga || '';
        }
        const realName = opt?.dataset?.nama || (sel.value.includes('|') ? sel.value.split('|')[0] : sel.value);
        const hidden = document.createElement('input');
        hidden.type='hidden'; hidden.name=sel.name; hidden.value=realName;
        row.appendChild(hidden);
        sel.removeAttribute('name');
      });
    }

    // Kirim AJAX
    const action = form.getAttribute('action');
    const method = (form.getAttribute('method')||'POST').toUpperCase();
    const data = new FormData(form);
    let fetchMethod = method;
    if(method==='PUT' || method==='DELETE'){ data.append('_method', method); fetchMethod='POST'; }

    const res = await apiFetch(action, { method: fetchMethod, body: data });

    if(res.status===422){
      const json = await res.json();
      for(const [name,msgs] of Object.entries(json.errors||{})){
        const input = form.querySelector(`[name="${name}"]`);
        if(input){
          input.classList.add('is-invalid');
          const fb = input.closest('.mb-2, .col-md-5, .col-12')?.querySelector('.invalid-feedback');
          if(fb) fb.textContent = msgs[0];
        }
      }
      return;
    }

    const json = await res.json().catch(()=>({ok:false}));
    if(!json.ok){ Swal.fire('Gagal', json.message || 'Aksi gagal.', 'error'); return; }

    // Update UI
    if(form.dataset.mode==='create-bm'){ location.reload(); }
    if(form.dataset.mode==='create'){
      document.querySelector(`#tbody-${json.item.bm_id}`).insertAdjacentHTML('beforeend', rowHtml(json.item));
      setSubtotal(json.item.bm_id, json.subtotal);
    }
    if(form.dataset.mode==='edit'){
      document.querySelector(`#row-item-${json.item.id}`).outerHTML = rowHtml(json.item);
      setSubtotal(json.item.bm_id, json.subtotal);
    }
    if(form.dataset.mode==='delete'){
      document.querySelector(`#row-item-${json.id}`)?.remove();
      setSubtotal(json.bm_id, json.subtotal);
    }

    bootstrap.Modal.getInstance(modal)?.hide();
    Swal.fire('Sukses', json.message || 'Berhasil.', 'success');
  });

  // ===== Hapus File/Header via SweetAlert + AJAX (tanpa 419) + BERSIHKAN PANEL =====
  document.body.addEventListener('click', async (e)=>{
    const btn = e.target.closest('.btn-delete-header');
    if(!btn) return;

    const url = btn.dataset.url;
    const id  = btn.dataset.id;

    const ok = await Swal.fire({
      title:'Hapus file?',
      text:'Seluruh item dalam file ini akan ikut terhapus.',
      icon:'warning', showCancelButton:true,
      confirmButtonText:'Ya, hapus', cancelButtonText:'Batal'
    });
    if(!ok.isConfirmed) return;

    const fd = new FormData();
    fd.append('_method','DELETE');
    fd.append('_token', window.csrfToken);

    const res  = await apiFetch(url, { method:'POST', body: fd });
    const json = await res.json().catch(()=>({ok:false}));

    if(json?.ok){
      // 1) Hapus kartu transaksinya
      const card = document.getElementById(`card-bm-${id}`);
      if(card){
        const supplierCard  = card.closest('.card');                 // kartu supplier
        const accordionBody = card.closest('.accordion-body');        // body tanggal
        const accordionItem = accordionBody?.closest('.accordion-item');

        card.remove();

        // 2) Update jumlah file di header tanggal
        if(accordionBody && accordionItem){
          const remainingFiles = accordionBody.querySelectorAll('[id^="card-bm-"]').length;
          const dateCountEl = accordionItem.querySelector('.accordion-button .date-count');
          if(dateCountEl) dateCountEl.textContent = `(${remainingFiles} file)`;

          // Kalau sudah 0 → hapus panel tanggal
          if(remainingFiles === 0){
            accordionItem.remove();
          }
        }

        // 3) Update jumlah transaksi di header supplier
        if(supplierCard){
          const supplierCountEl = supplierCard.querySelector('.card-header .supplier-count');
          const remainingTrans  = supplierCard.querySelectorAll('[id^="card-bm-"]').length;
          if(supplierCountEl) supplierCountEl.textContent = `${remainingTrans} transaksi`;

          // Kalau sudah 0 → hapus kartu supplier
          if(remainingTrans === 0){
            supplierCard.remove();
          }
        }
      }

      Swal.fire('Terhapus', json.message || 'File dihapus.', 'success');
    }else{
      Swal.fire('Gagal', json?.message || 'Tidak bisa menghapus file.', 'error');
    }
  });
});
</script>
@endpush
@endsection
