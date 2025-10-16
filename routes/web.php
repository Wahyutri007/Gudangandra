<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\BarangMasukController;
use App\Http\Controllers\BarangGradeController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\LayoutsController;

Route::get('/layout', [LayoutsController::class, 'index'])->name('layout.index');

// routes/web.php
Route::get('/barang_masuk/harga-by-tanggal', [\App\Http\Controllers\BarangMasukController::class,'getHargaByTanggal'])
    ->name('barang_masuk.harga');


/* ===== Barang Masuk ===== */
Route::get('/barang_masuk',                    [BarangMasukController::class, 'index'])->name('barang_masuk.index');
Route::get('/barang_masuk/create',             [BarangMasukController::class, 'create'])->name('barang_masuk.create');
Route::post('/barang_masuk/store',             [BarangMasukController::class, 'store'])->name('barang_masuk.store');
Route::put('/barang_masuk/{bm}/status',        [BarangMasukController::class, 'updateStatus'])->name('barang_masuk.status');
Route::delete('/barang_masuk/{bm}',            [BarangMasukController::class, 'destroy'])->name('barang_masuk.destroy');
Route::get('/barang_masuk/harga-by-tanggal',   [BarangMasukController::class, 'getHargaByTanggal'])->name('barang_masuk.harga');

/* Items (modal views) */
Route::get('/barang_masuk/{bm}/items/create',  [BarangMasukController::class, 'createItem'])->name('barang_masuk.items.create');
Route::get('/barang_masuk/items/{item}/edit',  [BarangMasukController::class, 'editItem'])->name('barang_masuk.items.edit');
Route::get('/barang_masuk/items/{item}/delete',[BarangMasukController::class, 'deleteItemView'])->name('barang_masuk.items.delete');

/* Items (actions) */
Route::post('/barang_masuk/{bm}/items',        [BarangMasukController::class, 'storeItem'])->name('barang_masuk.items.store');
Route::put('/barang_masuk/items/{item}',       [BarangMasukController::class, 'updateItem'])->name('barang_masuk.items.update');
Route::delete('/barang_masuk/items/{item}',    [BarangMasukController::class, 'destroyItem'])->name('barang_masuk.items.destroy');

/* ===== Barang Grade ===== */
Route::get('/barang_grade',            [BarangGradeController::class, 'index'])->name('barang_grade.index');
Route::get('/barang_grade/create',     [BarangGradeController::class, 'create'])->name('barang_grade.create');
Route::post('/barang_grade',           [BarangGradeController::class, 'store'])->name('barang_grade.store');
Route::put('/barang_grade/{grade}',    [BarangGradeController::class, 'update'])->name('barang_grade.update');
Route::delete('/barang_grade/{grade}', [BarangGradeController::class, 'destroy'])->name('barang_grade.destroy');

/* ===== Supplier ===== */
Route::get('/supplier',                [SupplierController::class, 'index'])->name('supplier.index');
Route::get('/supplier/create',         [SupplierController::class, 'create'])->name('supplier.create');
Route::post('/supplier/store',         [SupplierController::class, 'store'])->name('supplier.store');
Route::get('/supplier/{id}/edit',      [SupplierController::class, 'edit'])->name('supplier.edit');
Route::put('/supplier/{id}',           [SupplierController::class, 'update'])->name('supplier.update');
Route::delete('/supplier/{id}',        [SupplierController::class, 'destroy'])->name('supplier.destroy');

/* ===== Default ===== */
Route::get('/', fn() => redirect()->route('barang_masuk.index'));
