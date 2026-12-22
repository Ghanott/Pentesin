@props(['title' => 'Dashboard'])
@php
    $user = auth()->user();
    $displayName = $user?->name ?: ($user?->email ?: 'Operator');
    $initials = mb_strtoupper(mb_substr(trim($displayName), 0, 1));
@endphp
<!DOCTYPE html>
<html lang="id" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <x-favicon />
    <title>{{ $title }} - Pentesin</title>
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('pentesin-theme');
                if (saved !== 'light' && saved !== 'dark') {
                    saved = window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
                }
                document.documentElement.dataset.theme = saved;
                if (localStorage.getItem('pentesin-sidebar-collapsed') === '1') {
                    document.documentElement.classList.add('sidebar-collapsed');
                }
            } catch (_) {
                document.documentElement.dataset.theme = 'dark';
            }
        })();
    </script>
    @if(request()->routeIs('settings', 'scans.show'))
        @fonts
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body>
    <a class="skip-link" href="#main">Lewati navigasi</a>

    <div class="app-shell">
        <aside id="app-sidebar" class="navigation" aria-label="Navigasi aplikasi">
            <div class="sidebar-header">
                <a class="brand" href="{{ route('dashboard') }}" aria-label="Pentesin">
                    <img src="{{ asset('pentesin-mark.svg') }}" width="32" height="32" alt="">
                    <span class="brand-name">pentesin<span aria-hidden="true">.</span></span>
                </a>
                <button
                    type="button"
                    id="sidebar-collapse-btn"
                    class="icon-btn sidebar-collapse-btn"
                    aria-label="Ciutkan atau bentangkan sidebar"
                    aria-expanded="true"
                    title="Ciutkan sidebar"
                >
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
                </button>
                <button
                    type="button"
                    id="sidebar-close-btn"
                    class="icon-btn sidebar-close-btn"
                    aria-label="Tutup menu"
                >
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                </button>
            </div>

            <div class="nav-scroll">
                <div class="nav-group">
                    <div class="nav-section">Operasi</div>
                    <nav aria-label="Navigasi operasi">
                        <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')]) title="Pemindaian" aria-label="Pemindaian">
                            <svg class="nav-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="22" y1="12" x2="18" y2="12"></line><line x1="6" y1="12" x2="2" y2="12"></line><line x1="12" y1="6" x2="12" y2="2"></line><line x1="12" y1="22" x2="12" y2="18"></line></svg>
                            <span class="nav-label">Pemindaian</span>
                        </a>
                        <a href="{{ route('scans.history') }}" @class(['active' => request()->routeIs('scans.*')]) title="Riwayat Pemindaian" aria-label="Riwayat Pemindaian">
                            <svg class="nav-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                            <span class="nav-label">Riwayat Pemindaian</span>
                        </a>
                    </nav>
                </div>

                <div class="nav-group">
                    <div class="nav-section">Sistem</div>
                    <nav aria-label="Navigasi sistem">
                        <a href="{{ route('settings') }}" @class(['active' => request()->routeIs('settings', 'profiles.*')]) title="Konfigurasi LLM" aria-label="Konfigurasi LLM">
                            <svg class="nav-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="4" y1="21" x2="4" y2="14"></line><line x1="4" y1="10" x2="4" y2="3"></line><line x1="12" y1="21" x2="12" y2="12"></line><line x1="12" y1="8" x2="12" y2="3"></line><line x1="20" y1="21" x2="20" y2="16"></line><line x1="20" y1="12" x2="20" y2="3"></line><line x1="1" y1="14" x2="7" y2="14"></line><line x1="9" y1="8" x2="15" y2="8"></line><line x1="17" y1="16" x2="23" y2="16"></line></svg>
                            <span class="nav-label">Konfigurasi LLM</span>
                        </a>
                    </nav>
                </div>
            </div>

            <div class="nav-bottom">
                <div class="operator-pill" title="{{ $displayName }}">
                    <span class="operator-avatar" aria-hidden="true">{{ $initials }}</span>
                    <div class="operator-meta">
                        <span class="operator-name">{{ $displayName }}</span>
                        <span class="operator-role">Operator</span>
                    </div>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="nav-logout-btn" type="submit" title="Keluar" aria-label="Keluar">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                        <span>Keluar</span>
                    </button>
                </form>
            </div>
        </aside>

        <div id="nav-backdrop" class="nav-backdrop" aria-hidden="true"></div>

        <div class="workspace">
            <header class="topbar">
                <div class="topbar-left">
                    <button
                        type="button"
                        id="mobile-menu-btn"
                        class="mobile-menu-btn"
                        aria-controls="app-sidebar"
                        aria-expanded="false"
                    >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="3" y1="12" x2="21" y2="12"></line><line x1="3" y1="6" x2="21" y2="6"></line><line x1="3" y1="18" x2="21" y2="18"></line></svg>
                        <span>Menu</span>
                    </button>
                    <div class="topbar-breadcrumb">
                        <span class="topbar-app">Pentesin</span>
                        <span class="breadcrumb-separator" aria-hidden="true">/</span>
                        <span class="breadcrumb-current">{{ $title }}</span>
                    </div>
                </div>

                <div class="topbar-right">
                    <button
                        type="button"
                        id="cmd-trigger"
                        class="cmd-trigger-btn"
                        aria-label="Buka palet perintah"
                        title="Buka palet perintah (Ctrl+K)"
                    >
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                        <span class="cmd-trigger-text">Pintasan</span>
                        <kbd>Ctrl K</kbd>
                    </button>

                    <button
                        type="button"
                        id="theme-toggle"
                        class="theme-toggle-btn"
                        data-theme-toggle
                        aria-label="Ganti tema gelap atau terang"
                        title="Ganti tema gelap / terang"
                    >
                        <svg class="icon-sun" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="5"></circle><line x1="12" y1="1" x2="12" y2="3"></line><line x1="12" y1="21" x2="12" y2="23"></line><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line><line x1="1" y1="12" x2="3" y2="12"></line><line x1="21" y1="12" x2="23" y2="12"></line><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line></svg>
                        <svg class="icon-moon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path></svg>
                        <span class="theme-toggle-label" data-theme-label>Terang</span>
                    </button>
                </div>
            </header>

            <main id="main">
                @if(session('status'))
                    <div class="notice" role="status">{{ session('status') }}</div>
                @endif
                @if($errors->any())
                    <div class="notice error" role="alert">
                        <strong>Periksa kembali input.</strong>
                        <ul>
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                {{ $slot }}
            </main>
        </div>
    </div>

    <dialog id="command-palette" class="cmd-palette" aria-label="Palet perintah cepat">
        <div class="cmd-palette-head">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
            <input type="text" id="cmd-palette-input" class="cmd-palette-input" placeholder="Ketik halaman atau perintah…" autocomplete="off" aria-label="Cari halaman atau perintah">
            <kbd class="cmd-palette-esc">Esc</kbd>
        </div>
        <div id="cmd-palette-list" class="cmd-palette-list" role="listbox">
            <button type="button" class="cmd-palette-item" data-cmd-href="{{ route('dashboard') }}" data-keywords="pemindaian baru scan target dashboard">
                <span class="cmd-item-left"><span class="cmd-item-title">Pemindaian Baru</span></span>
                <span class="cmd-item-hint">/</span>
            </button>
            <button type="button" class="cmd-palette-item" data-cmd-href="{{ route('scans.history') }}" data-keywords="riwayat history pemindaian daftar scan">
                <span class="cmd-item-left"><span class="cmd-item-title">Riwayat Pemindaian</span></span>
                <span class="cmd-item-hint">/history</span>
            </button>
            <button type="button" class="cmd-palette-item" data-cmd-href="{{ route('settings') }}" data-keywords="konfigurasi llm settings api key model web search">
                <span class="cmd-item-left"><span class="cmd-item-title">Konfigurasi LLM &amp; Integrasi</span></span>
                <span class="cmd-item-hint">/settings</span>
            </button>
            <button type="button" class="cmd-palette-item" data-cmd-action="toggle-theme" data-keywords="tema gelap terang dark light mode">
                <span class="cmd-item-left"><span class="cmd-item-title">Ganti Tema (Gelap / Terang)</span></span>
                <span class="cmd-item-hint">theme</span>
            </button>
        </div>
        <div id="cmd-palette-empty" class="cmd-palette-empty" hidden>Tidak ada perintah yang cocok.</div>
    </dialog>

    @livewireScripts
</body>
</html>
