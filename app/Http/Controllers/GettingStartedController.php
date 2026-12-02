<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Services\GettingStarted;
use App\Services\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class GettingStartedController extends Controller
{
    public function index(GettingStarted $guide)
    {
        return view('warehouse.getting-started',['setup'=>$guide->summary()]);
    }

    public function zeroStart(Request $request)
    {
        Gate::authorize('manage');
        $request->validate(['confirm_zero'=>'required|accepted'],['confirm_zero.accepted'=>'Centang hanya jika benar-benar tidak ada saldo usaha sebelumnya.','confirm_zero.required'=>'Konfirmasikan kondisi saldo awal terlebih dahulu.']);
        DB::transaction(function() use($request) {
            DB::table('business_locks')->where('id',1)->lockForUpdate()->first();
            if(Document::whereNotNull('finalized_at')->exists()) return;
            $before=DB::table('settings')->where('key','onboarding_zero_start')->first();
            DB::table('settings')->updateOrInsert(['key'=>'onboarding_zero_start'],['value'=>'acknowledged']);
            app(Warehouse::class)->audit($request->user()->id,'onboarding.zero_start','settings',null,$before?(array)$before:null,['key'=>'onboarding_zero_start','value'=>'acknowledged'],'Pemilik mengonfirmasi tidak ada uang, stok, utang, atau piutang lama. Tidak ada transaksi yang dibuat.');
        });
        return redirect()->route('getting-started')->with('success','Pilihan awal tersimpan. Tidak ada saldo atau transaksi contoh yang dibuat.');
    }
}
