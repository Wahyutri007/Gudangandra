<x-auth-layout title="Masuk"><h1>Masuk ke gudang Anda</h1><p class="muted">Satu tempat untuk seluruh kegiatan gudang.</p>
<x-simulation-notice/>
@if($errors->any())<div class="alert error gap" role="alert">{{ $errors->first() }}</div>@endif
<form method="POST" action="{{ route('login') }}" class="stack">@csrf<label class="field">Email<input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus></label><label class="field">Kata sandi<input type="password" name="password" autocomplete="current-password" required></label><label class="row"><input type="checkbox" name="remember" value="1"> Ingat saya</label><button class="btn">Masuk <x-icon name="arrow"/></button></form>
@if(app()->environment('local') && !\App\Models\User::admins()->exists())<p class="gap muted">Penggunaan pertama? <a class="positive" href="{{ route('setup') }}">Buat akun Admin</a>.</p>@endif
</x-auth-layout>
