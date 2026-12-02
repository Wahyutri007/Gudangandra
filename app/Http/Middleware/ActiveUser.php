<?php

namespace App\Http\Middleware;

use App\Services\Closing;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ActiveUser
{
    public function handle(Request $r, Closure $next)
    {
        $user = $r->user();
        if (! $user?->active || (! $user->isAdmin() && ! $user->isCashier())) {
            Auth::logout();
            $r->session()->invalidate();

            return redirect('/login');
        }
        if (Cache::add('warehouse-recover-'.today()->toDateString(), true, 60)) {
            try {
                app(Closing::class)->recover();
            } catch (\Throwable $e) {
                Log::error('Pemulihan tutup buku gagal', ['error' => $e->getMessage()]);
                $r->session()->flash('warning', 'Pemulihan tutup buku gagal. Periksa halaman tutup buku dan log server.');
            }
        }

        return $next($r);
    }
}
