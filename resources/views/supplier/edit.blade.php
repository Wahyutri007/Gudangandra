@extends('layouts.app')

@section('content')
<div class="card shadow-sm">
    <div class="card-header bg-warning text-white">Edit Supplier</div>
    <div class="card-body">
        <form action="{{ route('supplier.update', $supplier->id) }}" method="POST">
            @csrf @method('PUT')
            <div class="mb-3">
                <label>Nama Supplier</label>
                <input type="text" name="nama" value="{{ $supplier->nama }}" class="form-control" required>
            </div>
            <div class="mb-3">
                <label>Alamat</label>
                <input type="text" name="alamat" value="{{ $supplier->alamat }}" class="form-control">
            </div>
            <div class="mb-3">
                <label>Telepon</label>
                <input type="text" name="telepon" value="{{ $supplier->telepon }}" class="form-control">
            </div>
            <button class="btn btn-warning">Update</button>
        </form>
    </div>
</div>
@endsection
