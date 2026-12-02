<?php

return [
    'required' => ':attribute wajib diisi.', 'string' => ':attribute harus berupa teks.',
    'numeric' => ':attribute harus berupa angka.', 'integer' => ':attribute harus berupa bilangan bulat.',
    'array' => ':attribute harus berupa daftar.', 'email' => 'Format email tidak sesuai.',
    'confirmed' => 'Konfirmasi :attribute tidak sama.', 'unique' => ':attribute sudah digunakan.',
    'exists' => ':attribute tidak ditemukan atau tidak sesuai.', 'in' => 'Pilihan :attribute tidak valid.',
    'date' => ':attribute harus berupa tanggal yang valid.', 'date_format' => 'Format :attribute harus :format.',
    'before' => ':attribute harus sebelum :date.', 'before_or_equal' => ':attribute tidak boleh melewati :date.',
    'after_or_equal' => ':attribute harus pada atau setelah :date.', 'uuid' => 'Kunci permintaan tidak valid. Muat ulang formulir.',
    'decimal' => ':attribute harus memiliki :decimal angka desimal.', 'file' => ':attribute harus berupa berkas.',
    'mimes' => 'Jenis :attribute harus :values.', 'mimetypes' => 'Jenis :attribute harus :values.',
    'min' => ['string' => ':attribute minimal :min karakter.', 'numeric' => ':attribute minimal :min.', 'array' => ':attribute minimal :min baris.', 'file' => ':attribute minimal :min KB.'],
    'max' => ['string' => ':attribute maksimal :max karakter.', 'numeric' => ':attribute maksimal :max.', 'array' => ':attribute maksimal :max baris.', 'file' => ':attribute maksimal :max KB.'],
    'attributes' => ['name' => 'Nama', 'email' => 'Email', 'password' => 'Kata sandi', 'evidence' => 'Bukti', 'operational_date' => 'Tanggal operasional', 'cash_account_id' => 'Rekening', 'party_id' => 'Pihak', 'items' => 'Rincian barang', 'weights' => 'Penimbangan', 'price' => 'Harga', 'amount' => 'Nominal', 'reason' => 'Alasan'],
];
