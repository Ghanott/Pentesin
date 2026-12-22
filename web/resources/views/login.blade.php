<!DOCTYPE html>
<html lang="id" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-favicon />
    <title>Masuk - Pentesin</title>
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('pentesin-theme');
                if (saved !== 'light' && saved !== 'dark') {
                    saved = window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
                }
                document.documentElement.dataset.theme = saved;
            } catch (_) {
                document.documentElement.dataset.theme = 'dark';
            }
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="login-body">
    <header class="login-topbar">
        <span class="login-wordmark">
            <img src="{{ asset('pentesin-mark.svg') }}" width="48" height="48" alt="">
            <span>pentesin<span aria-hidden="true">.</span></span>
        </span>

        <button
            type="button"
            class="theme-toggle-btn"
            data-theme-toggle
            aria-label="Ganti tema gelap atau terang"
            title="Ganti tema gelap / terang"
        >
            <svg class="icon-sun" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="5"></circle><line x1="12" y1="1" x2="12" y2="3"></line><line x1="12" y1="21" x2="12" y2="23"></line><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line><line x1="1" y1="12" x2="3" y2="12"></line><line x1="21" y1="12" x2="23" y2="12"></line><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line></svg>
            <svg class="icon-moon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path></svg>
        </button>
    </header>

    <img class="login-landscape" src="{{ asset('pentesin-lighthouse.webp') }}" width="1122" height="1402" alt="" fetchpriority="high">

    <main class="login-access">
        <h1>Selamat <em>datang</em></h1>
        <p>Masuk ke akun Pentesin Anda.</p>

        @if($errors->any())
            <div class="alert-error" role="alert">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="8" x2="12" y2="12"></line>
                    <line x1="12" y1="16" x2="12.01" y2="16"></line>
                </svg>
                <span>{{ $errors->first() }}</span>
            </div>
        @endif

        <form method="POST" action="{{ route('login.submit') }}" class="login-form">
            @csrf

            <div class="form-group">
                <label for="email" class="form-label">Email</label>
                <div class="input-wrapper">
                    <svg class="field-icon" viewBox="0 0 24 24" aria-hidden="true">
                        <rect x="2" y="4" width="20" height="16" rx="3"/>
                        <path d="m3 6 9 7 9-7"/>
                    </svg>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        autocomplete="username"
                        value="{{ old('email') }}"
                        placeholder="nama@contoh.com"
                        class="form-input"
                        required
                        autofocus
                    >
                </div>
            </div>

            <div class="form-group">
                <label for="password" class="form-label">Kata sandi</label>
                <div class="input-wrapper">
                    <svg class="field-icon" viewBox="0 0 24 24" aria-hidden="true">
                        <rect x="4" y="10" width="16" height="12" rx="3"/>
                        <path d="M7 10V7a5 5 0 0 1 10 0v3m-5 5v2"/>
                    </svg>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        autocomplete="current-password"
                        placeholder="Masukkan kata sandi"
                        class="form-input has-trailing-btn"
                        required
                    >
                    <button
                        type="button"
                        class="password-toggle-btn"
                        data-password-toggle
                        aria-label="Tampilkan kata sandi"
                    >
                        <svg data-eye-show width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"></path>
                            <circle cx="12" cy="12" r="3"></circle>
                        </svg>
                        <svg data-eye-hide width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display: none;" aria-hidden="true">
                            <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"></path>
                            <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"></path>
                            <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"></path>
                            <line x1="2" y1="2" x2="22" y2="22"></line>
                        </svg>
                    </button>
                </div>
            </div>

            <button type="submit" class="submit-btn">
                Masuk
                <svg width="22" height="18" viewBox="0 0 22 18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M2 9h18m-6-6 6 6-6 6"/>
                </svg>
            </button>
        </form>
    </main>

    <footer class="login-footer">
        <svg width="76" height="14" viewBox="0 0 76 14" aria-hidden="true">
            <g id="trace">
                <path d="M0 11h38l8-8h24m-5 8H49"/>
                <circle cx="72" cy="3" r="2"/>
                <circle cx="67" cy="11" r="2"/>
            </g>
        </svg>
        <span>&copy; {{ date('Y') }} Pentesin</span>
        <svg width="76" height="14" viewBox="0 0 76 14" aria-hidden="true">
            <use href="#trace"/>
        </svg>
    </footer>
</body>
</html>
