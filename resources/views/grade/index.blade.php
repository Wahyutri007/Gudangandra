@extends('layouts.app')

@section('content')
<div class="card shadow-sm">
  <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
    <span>📅 Daftar Harga Grade Harian</span>
    <a href="{{ route('barang_grade.create') }}" class="btn btn-light btn-sm fw-bold">+ Tambah Harga</a>
  </div>

  <div class="card-body">
    @if($grades->isEmpty())
      <div class="alert alert-warning">Belum ada data harga grade harian.</div>
    @endif

    @foreach($grades as $tanggal => $list)
      <div class="mb-3">
        <div class="folder text-success fw-semibold" 
             style="cursor:pointer;" 
             data-bs-toggle="collapse" 
             data-bs-target="#tgl{{ md5($tanggal) }}">
          📁 {{ \Carbon\Carbon::parse($tanggal)->translatedFormat('d F Y') }}
        </div>

        <div class="collapse mt-2" id="tgl{{ md5($tanggal) }}">
          <table class="table table-bordered table-hover table-sm align-middle">
            <thead class="table-light text-center">
              <tr>
                <th>Nama Barang</th>
                <th>Grade</th>
                <th>Harga/Kg</th>
              </tr>
            </thead>
            <tbody>
              @foreach($list as $g)
                @if(is_object($g))
                  <tr>
                    <td>{{ $g->nama_barang }}</td>
                    <td class="text-center">{{ $g->grade }}</td>
                    <td class="text-end">{{ number_format($g->harga_perkilo, 0, ',', '.') }}</td>
                  </tr>
                @endif
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    @endforeach
  </div>
</div>
@endsection
