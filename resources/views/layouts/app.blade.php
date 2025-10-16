<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Gudang Sayur Andra</title>

  {{-- CSRF untuk semua AJAX --}}
  <meta name="csrf-token" content="{{ csrf_token() }}">

  {{-- Bootstrap --}}
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

  <style>
    body{background:#f9fafb}
    .navbar{background:#198754}
    .navbar .nav-link,.navbar .navbar-brand{color:#fff!important}
    .container-main{margin-top:80px;margin-bottom:40px}
    footer{background:#198754;color:#fff;text-align:center;padding:10px 0}
    @media(max-width:768px){.navbar-brand{font-size:1.1rem}}
  </style>

  <script>
    // Helper global untuk fetch dengan CSRF + cookie sesi
    window.csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    window.apiFetch = (url, opts = {}) => {
      const headers = Object.assign(
        { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': window.csrfToken },
        (opts.headers || {})
      );
      return fetch(url, Object.assign({ headers, credentials: 'same-origin' }, opts));
    };
  </script>
</head>
<body>
  {{-- Navbar --}}
  <nav class="navbar navbar-expand-lg fixed-top shadow">
    <div class="container">
      <a class="navbar-brand fw-bold" href="{{ url('/') }}">Gudang Sayur Andra</a>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav">
        <span class="navbar-toggler-icon"></span>
      </button>
      <div id="nav" class="collapse navbar-collapse">
        <ul class="navbar-nav ms-auto">
          <li class="nav-item"><a class="nav-link" href="{{ url('/supplier') }}">Supplier</a></li>
          <li class="nav-item"><a class="nav-link" href="{{ url('/barang_masuk') }}">Barang Masuk</a></li>
          <li class="nav-item"><a class="nav-link" href="{{ url('/barang_grade') }}">Harga Grade</a></li>
        </ul>
      </div>
    </div>
  </nav>

  <main class="container container-main">
    @yield('content')
  </main>

  <footer>
    <div class="container"><small>© {{ date('Y') }} Gudang Sayur Andra</small></div>
  </footer>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
  @stack('scripts')
</body>
</html>
