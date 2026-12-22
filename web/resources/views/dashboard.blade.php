<x-layout title="Pemindaian">
    <div class="scan-launch-page">
        <header class="launch-banner">
            <img src="{{ asset('pentesin-computers.webp') }}" width="2172" height="724" alt="">
            <h1>Pemindaian <em>baru</em></h1>
            <a class="launch-history-link" href="{{ route('scans.history') }}">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                <span>Riwayat pemindaian</span>
            </a>
        </header>
        <livewire:scan-form />
    </div>
</x-layout>
