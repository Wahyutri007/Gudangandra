<x-layout title="Mulai & urutan">
<x-page-header title="Mulai dari sini, ikuti urutannya" description="Isi persiapan satu kali. Sesudah itu, kegiatan harian tinggal mengikuti langkah di layar."><a class="btn secondary" href="{{ route('guide') }}">Lihat alur harian</a></x-page-header>
<section class="setup-overview"><div><div class="eyebrow">Persiapan pertama</div><h2>{{ $setup['done'] }} dari {{ $setup['total'] }} bagian sudah tersedia</h2><p>{{ $setup['next'] ? 'Berikutnya: '.$setup['next']['title'].'.' : 'Data dasar sudah tersedia. Anda bisa mulai mencatat kegiatan gudang.' }}</p>@if($setup['next'])<a class="btn secondary gap" href="#{{ $setup['next']['key'] }}">Lanjutkan bagian yang belum diisi →</a>@endif</div><div class="setup-count">{{ $setup['done'] }}/{{ $setup['total'] }}</div></section>
<p class="small muted gap">Bagian yang sudah terisi ditandai otomatis. Status tersedia menunjukkan data dasarnya ada; periksa kembali apakah sesuai keadaan usaha Anda.</p>
@cannot('manage')<div class="alert gap">Persiapan data dilakukan oleh pemilik. Petugas bisa memakai nama dan harga yang sudah disiapkan, lalu mengikuti langkah pada Sayur masuk atau Kirim sayur.</div>@endcannot
<ol class="setup-list">
@foreach($setup['steps'] as $index=>$step)
@php($current=($setup['next']['key']??null)===$step['key'])
<li @class(['card','setup-card','recommended'=>$current]) id="{{ $step['key'] }}"><div class="setup-step-header"><span @class(['setup-step-number','ready'=>$step['done']])>@if($step['done'])<x-icon name="check"/>@else{{ $index+1 }}@endif</span><div class="grow"><span class="small muted">Langkah {{ $index+1 }}</span><h2>{{ $step['title'] }}</h2></div><span @class(['badge','neutral'=>!$step['done']])>{{ $step['done']?'Tersedia':($current?'Isi sekarang':'Berikutnya') }}</span></div><div class="setup-step-content"><p>{{ $step['description'] }}</p><p class="small muted gap">{{ $step['note'] }}</p>
@can('manage')
@if($current && in_array($step['key'],['suppliers','customers']))
<form method="POST" action="{{ route('master.save',$step['key']==='suppliers'?'farmers':'customers') }}" class="stack gap">@csrf<input type="hidden" name="return_to" value="getting-started"><label class="field">{{ $step['key']==='suppliers'?'Nama supplier / petani':'Nama pembeli / toke' }}<input name="name" value="{{ old('name') }}" required maxlength="150" placeholder="{{ $step['key']==='suppliers'?'Contoh: Pak Ahmad':'Contoh: Toke Budi' }}"></label><label class="field">Nomor telepon (boleh kosong)<input name="phone" value="{{ old('phone') }}" inputmode="tel" maxlength="30" placeholder="Contoh: 0812…"></label><button class="btn">Simpan {{ $step['key']==='suppliers'?'supplier':'pembeli' }} & lanjut</button></form>
@elseif($current && $step['key']==='products')
<form method="POST" action="{{ route('catalog.prepare') }}" class="gap">@csrf<button class="btn">Siapkan daftar sayur bawaan</button></form>
@elseif($current && $step['key']==='cash')
<form method="POST" action="{{ route('master.save','cash') }}" class="stack gap">@csrf<input type="hidden" name="return_to" value="getting-started"><input type="hidden" name="kind" value="cash"><input type="hidden" name="name" value="Kas tunai"><button class="btn">Siapkan catatan uang kas</button></form>
@elseif($current && $step['key']==='balances')
<div class="opening-choices gap"><div><h3>Usaha sudah berjalan?</h3><p class="small muted">Isi uang kas, stok, serta utang/piutang lama sesuai catatan sebenarnya. Tiap jenis saldo dicatat terpisah.</p><a class="btn gap" href="{{ $step['url'] }}">Isi saldo usaha sebelumnya →</a></div><div><h3>Benar-benar mulai dari nol?</h3><p class="small muted">Gunakan pilihan ini hanya jika belum ada uang, stok, utang, atau piutang lama. Jika ada modal kas, masukkan melalui saldo awal.</p><form method="POST" action="{{ route('getting-started.zero') }}" class="stack gap">@csrf<label class="row small"><input type="checkbox" name="confirm_zero" value="1" required> Saya mulai tanpa uang, stok, utang, dan piutang lama.</label><button class="btn secondary">Lanjut tanpa saldo lama</button></form></div></div>
@endif
<div class="row gap"><a class="text-action" href="{{ $step['url'] }}">{{ $step['done']?'Periksa / tambah data':'Buka pengaturan bagian ini' }} →</a>@if($step['key']==='balances' && $step['done'])<a class="text-action" href="{{ route('reports') }}">Cocokkan saldo laporan →</a>@endif</div>
@endcan
</div></li>
@endforeach
</ol>
<section class="card setup-finish" id="siap"><div><div class="eyebrow">Sesudah persiapan</div><h2>Jalankan kegiatan harian</h2><p class="muted">Sayur masuk → kirim ke pembeli → terima uang → bayar supplier → periksa akhir hari.</p></div><div class="row"><a class="btn" href="{{ route('transactions.create','purchase') }}">Mulai catat sayur masuk</a><a class="btn secondary" href="{{ route('guide') }}">Lihat langkah lengkap</a></div></section>
</x-layout>
