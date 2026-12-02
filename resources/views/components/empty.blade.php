@props(['title'=>'Belum ada data','description'=>'Data akan tampil setelah Anda mencatat transaksi.'])
<div class="empty"><x-icon name="box"/><h3>{{ $title }}</h3><p>{{ $description }}</p>{{ $slot }}</div>
