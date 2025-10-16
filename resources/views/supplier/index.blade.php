@extends('layouts.app')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4>Daftar Supplier</h4>
    <a href="{{ route('supplier.create') }}" class="btn btn-success btn-sm">+ Tambah Supplier</a>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

<div class="table-responsive">
    <table class="table table-bordered align-middle">
        <thead class="table-light">
            <tr>
                <th>Nama</th>
                <th>Alamat</th>
                <th>Telepon</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($suppliers as $s)
            <tr>
                <td>{{ $s->nama_supplier }}</td>
                <td>{{ $s->alamat ?? '-' }}</td>
                <td>{{ $s->telepon ?? '-' }}</td>
                <td>
                    <a href="{{ route('supplier.edit', $s->id) }}" class="btn btn-warning btn-sm">Edit</a>
                    <form action="{{ route('supplier.destroy', $s->id) }}" method="POST" class="d-inline">
                        @csrf @method('DELETE')
                        <button onclick="return confirm('Hapus supplier ini?')" class="btn btn-danger btn-sm">Hapus</button>
                    </form>
                </td>
            </tr>
            @empty
            <tr><td colspan="4" class="text-center">Belum ada supplier.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
