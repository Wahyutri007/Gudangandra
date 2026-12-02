<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $r)
    {
        $credentials = $r->validate(['email' => 'required|email', 'password' => 'required|string']);
        $key = Str::lower($credentials['email']).'|'.$r->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Terlalu banyak percobaan. Coba kembali dalam '.RateLimiter::availableIn($key).' detik.']);
        }
        if (! Auth::attempt($credentials + ['active' => true, 'role' => [...User::ADMIN_ROLES, ...User::CASHIER_ROLES]], $r->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi tidak sesuai.']);
        }
        RateLimiter::clear($key);
        $r->session()->regenerate();

        return redirect()->intended('/');
    }

    public function setup(Request $r)
    {
        abort_unless(app()->environment('local') && ! User::admins()->exists(), 404);
        if ($r->isMethod('get')) {
            return view('auth.setup');
        }
        $data = $r->validate(['name' => 'required|string|max:100', 'email' => 'required|email|max:150', 'password' => 'required|string|min:12|confirmed']);
        $user = DB::transaction(function () use ($data) {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            abort_if(User::admins()->exists(), 403);

            $user = User::create($data + ['role' => 'admin', 'active' => true]);
            app(\App\Services\Catalog::class)->prepare($user);
            return $user;
        });
        Auth::login($user);
        $r->session()->regenerate();

        return redirect()->route('getting-started');
    }

    public function logout(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect('/login');
    }
}
