@props(['status'])
@php($labels=['draft'=>'Sementara','waiting'=>'Menunggu sortir','final'=>'Selesai','reversed'=>'Dikoreksi','cancelled'=>'Dibatalkan','auto_unverified'=>'Otomatis · belum diperiksa','verified'=>'Kas sudah diperiksa','manual'=>'Ditutup manual','review'=>'Perlu pemeriksaan'])
<span @class(['badge','warning'=>in_array($status,['waiting','auto_unverified','manual']),'neutral'=>$status==='draft','danger'=>in_array($status,['reversed','review'])])>{{ $labels[$status]??$status }}</span>
