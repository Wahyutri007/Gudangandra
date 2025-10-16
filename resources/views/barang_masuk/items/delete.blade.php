{{-- Partial: Delete Item --}}
<div class="modal-header">
  <h5 class="modal-title">Hapus Item #{{ $item->id }}</h5>
  <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
</div>

<form class="ajax-form" method="POST" action="{{ route('barang_masuk.items.destroy', $item->id) }}" data-mode="delete">
  @csrf @method('DELETE')
  <div class="modal-body">
    <p>Anda akan menghapus item berikut:</p>
    <ul class="mb-3">
      <li><strong>Barang:</strong> {{ $item->nama_barang }}</li>
      <li><strong>Grade:</strong> {{ $item->grade }}</li>
      <li><strong>Kilo:</strong> {{ number_format($item->jumlah_kilo, 2, ',', '.') }}</li>
      <li><strong>Harga/Kg:</strong> Rp {{ number_format($item->harga_perkilo, 0, ',', '.') }}</li>
      <li><strong>Total:</strong> Rp {{ number_format($item->total_harga, 0, ',', '.') }}</li>
    </ul>
    <div class="alert alert-warning">Tindakan ini tidak bisa dibatalkan.</div>
    {{-- agar handler bisa tahu row mana yang dihapus bila backend tidak mengembalikan id --}}
    <input type="hidden" name="id" value="{{ $item->id }}">
  </div>
  <div class="modal-footer">
    <button class="btn btn-danger">Hapus</button>
  </div>
</form>
