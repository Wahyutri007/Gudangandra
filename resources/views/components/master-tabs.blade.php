@props(['kind'])
@php
    [$label,$tabs] = match($kind) {
        'products','grades','prices' => ['Data sayur',['products'=>'Data sayur','prices'=>'Harga sayur']],
        'farmers','vendors' => ['Data petani',['farmers'=>'Data petani','vendors'=>'Toko pupuk']],
        'customers' => ['Data toke',['customers'=>'Pembeli']],
        'employees' => ['Data karyawan',['employees'=>'Karyawan']],
        'farms','cycles' => ['Data ladang',['farms'=>'Ladang sendiri']],
        'categories' => ['Data operasional',['categories'=>'Kategori kebutuhan']],
        'cash' => ['Arsip rekening',['cash'=>'Rekening lama']],
        default => ['Pengaturan',['users'=>'Pengguna']],
    };
    $activeKind = $kind === 'grades' ? 'products' : $kind;
@endphp
<nav class="tabs" aria-label="{{ $label }}">@foreach($tabs as $key=>$text)@if(auth()->user()->can($key==='prices'?'set-prices':'manage'))<a @class(['tab','active'=>$activeKind===$key]) href="{{ route('master.index',$key) }}" @if($activeKind===$key) aria-current="page" @endif>{{ $text }}</a>@endif @endforeach</nav>
