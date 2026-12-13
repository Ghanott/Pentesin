<!DOCTYPE html>
<html lang="id" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · Pentesin</title>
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
        <div class="brand">
            <span class="brand-mark" aria-hidden="true">#p<span class="brand-cursor">_</span></span>
            <span class="brand-name">pentesin</span>
        </div>

        <button
            type="button"
            class="theme-toggle-btn"
            data-theme-toggle
            aria-label="Ganti tema gelap atau terang"
            title="Ganti tema gelap / terang"
        >
            <svg class="icon-sun" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="5"></circle><line x1="12" y1="1" x2="12" y2="3"></line><line x1="12" y1="21" x2="12" y2="23"></line><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line><line x1="1" y1="12" x2="3" y2="12"></line><line x1="21" y1="12" x2="23" y2="12"></line><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line></svg>
            <svg class="icon-moon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path></svg>
            <span class="theme-toggle-label" data-theme-label>Terang</span>
        </button>
    </header>

    <main class="login-shell">
        <section class="login-brand-panel" aria-label="Ringkasan platform">
            <div>
                <h1 class="login-headline">Orkestrasi Pengujian Penetrasi Otonom</h1>
                <p class="login-lead">Jalankan asesmen keamanan web dan API secara terstruktur dalam sandbox terisolasi, pantau topologi agent secara langsung, dan ekspor laporan siap audit.</p>
            </div>

            <div class="login-capabilities">
                <article class="login-cap-item">
                    <div class="login-cap-icon" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"></rect><path d="m9 12 2 2 4-4"></path></svg>
                    </div>
                    <div>
                        <h2>Sandbox Multi-Agent Terisolasi</h2>
                        <p>Eksekusi alat uji berjalan dalam kontainer terpisah dengan kontrol laju trafik dan cakupan terukur.</p>
                    </div>
                </article>

                <article class="login-cap-item">
                    <div class="login-cap-icon" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5" r="3"></circle><circle cx="6" cy="12" r="3"></circle><circle cx="18" cy="19" r="3"></circle><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"></line><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"></line></svg>
                    </div>
                    <div>
                        <h2>Peta Grafis &amp; Telemetri Langsung</h2>
                        <p>Inspeksi transkrip perintah, temuan kerentanan, serta arahkan agent langsung selama pemindaian.</p>
                    </div>
                </article>

                <article class="login-cap-item">
                    <div class="login-cap-icon" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                    </div>
                    <div>
                        <h2>Laporan PTES &amp; Matriks VA</h2>
                        <p>Dokumentasi lengkap bukti PoC, klasifikasi CVSS, serta status cakupan aman hingga tindak lanjut.</p>
                    </div>
                </article>
            </div>
        </section>

        <section class="login-card-wrap" aria-labelledby="login-heading">
            <div class="login-card-modern">
                <header class="login-card-head">
                    <h2 id="login-heading" class="login-title">Masuk ke Akun</h2>
                    <p class="login-subtitle">Masukkan email dan kata sandi akun operator Anda.</p>
                </header>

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
                        <input
                            id="email"
                            name="email"
                            type="email"
                            autocomplete="username"
                            value="{{ old('email') }}"
                            placeholder="nama@email.com"
                            class="form-input"
                            required
                            autofocus
                        >
                    </div>

                    <div class="form-group">
                        <label for="password" class="form-label">Kata Sandi</label>
                        <div class="input-wrapper">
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
                        <span>Masuk</span>
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M5 12h14"></path>
                            <path d="m12 5 7 7-7 7"></path>
                        </svg>
                    </button>
                </form>
            </div>
        </section>
    </main>

    <footer class="login-footer">
        <span>&copy; {{ date('Y') }} Pentesin · Konsol Pengujian Keamanan</span>
    </footer>
</body>
</html>
