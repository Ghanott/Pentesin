<x-layout title="Konfigurasi LLM">
    <div class="settings-page">
        <header class="launch-banner">
            <img src="{{ asset('pentesin-mainframe.webp') }}" width="2172" height="724" alt="">
            <h1>Konfigurasi <em>LLM</em></h1>
            <a class="launch-history-link" href="#integrasi">Integrasi Web Search</a>
        </header>

        <div class="settings-grid">
            <section class="settings-card">
                <header class="card-head">
                    <h2>Koneksi baru</h2>
                    <p>API key disimpan terenkripsi dan tidak ditampilkan kembali.</p>
                </header>

                <form method="POST" action="{{ route('profiles.store') }}" class="profile-form">
                    @csrf

                    <div class="field">
                        <label for="new-name">Nama koneksi</label>
                        <input id="new-name" name="name" type="text" required maxlength="120" value="{{ old('name') }}" placeholder="Contoh: GPT-4o produksi" autocomplete="off">
                        <p class="field-hint">Nama ini muncul di daftar profil pemindaian.</p>
                    </div>

                    <div class="field">
                        <label for="new-url">URL API</label>
                        <input id="new-url" name="api_base" type="url" required maxlength="2048" value="{{ old('api_base') }}" placeholder="https://api.openai.com/v1" autocomplete="off" spellcheck="false" class="input-mono">
                        <p class="field-hint">Endpoint OpenAI-compatible, termasuk <code>/v1</code>.</p>
                    </div>

                    <div class="field">
                        <label for="new-key">API key</label>
                        <div class="input-wrapper">
                            <input id="new-key" name="api_key" type="password" autocomplete="new-password" maxlength="4096" placeholder="sk-..." class="has-trailing-btn">
                            <button type="button" class="password-toggle-btn" data-password-toggle aria-label="Tampilkan API key">
                                <svg data-eye-show width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                <svg data-eye-hide width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display: none;" aria-hidden="true"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"></path><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"></path><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"></path><line x1="2" y1="2" x2="22" y2="22"></line></svg>
                            </button>
                        </div>
                        <p class="field-hint">Kosongkan jika penyedia tidak memerlukan API key.</p>
                    </div>

                    <div class="field">
                        <label for="new-model">Model</label>
                        <input id="new-model" name="model" type="text" required maxlength="200" value="{{ old('model') }}" placeholder="gpt-4o" autocomplete="off" spellcheck="false" class="input-mono">
                        <p class="field-hint">Gunakan nama model yang ditentukan penyedia.</p>
                    </div>

                    <button class="btn-primary" type="submit">Simpan koneksi</button>
                </form>
            </section>

            <section class="settings-list">
                <header class="list-head">
                    <h2>Koneksi tersimpan <span class="profile-count">{{ $profiles->count() }}</span></h2>
                    @if($profiles->isNotEmpty())
                        <p>Tes mengirim satu pesan singkat. Perubahan berlaku untuk pemindaian berikutnya.</p>
                    @endif
                </header>

                @forelse($profiles as $profile)
                    <article class="profile-card">
                        <div class="profile-top">
                            <div class="profile-identity">
                                <h3>{{ $profile->name }}</h3>
                                <span class="profile-model">{{ $profile->model }}</span>
                            </div>
                            <span class="key-tag">{{ $profile->has_key ? 'Key tersimpan' : 'Tanpa key' }}</span>
                        </div>

                        <p class="profile-endpoint">{{ $profile->api_base ?: 'Endpoint bawaan provider' }}</p>

                        <div class="profile-actions">
                            <form method="POST" action="{{ route('profiles.test', $profile->id) }}" data-model-test class="test-form">
                                @csrf
                                <button class="btn-row" type="submit">Tes koneksi</button>
                                <span class="connection-result" data-test-status role="status" aria-live="polite"></span>
                            </form>

                            <form method="POST" action="{{ route('profiles.destroy', $profile->id) }}" data-confirm="Hapus koneksi ini? Pemindaian yang sudah dibuat tetap memakai konfigurasi awalnya.">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-row is-danger">Hapus</button>
                            </form>
                        </div>

                        <details class="profile-edit">
                            <summary>Edit koneksi</summary>
                            <form method="POST" action="{{ route('profiles.update', $profile->id) }}" class="profile-form">
                                @csrf
                                @method('PUT')

                                <div class="field">
                                    <label for="name-{{ $profile->id }}">Nama koneksi</label>
                                    <input id="name-{{ $profile->id }}" name="name" type="text" required maxlength="120" value="{{ $profile->name }}">
                                </div>

                                <div class="field">
                                    <label for="url-{{ $profile->id }}">URL API</label>
                                    <input id="url-{{ $profile->id }}" name="api_base" type="url" required maxlength="2048" value="{{ $profile->api_base }}" class="input-mono">
                                </div>

                                <div class="field">
                                    <label for="key-{{ $profile->id }}">API key</label>
                                    <input id="key-{{ $profile->id }}" name="api_key" type="password" autocomplete="new-password" maxlength="4096" placeholder="{{ $profile->has_key ? 'Kosongkan jika tidak diubah' : 'Masukkan API key' }}">
                                </div>

                                <div class="field">
                                    <label for="model-{{ $profile->id }}">Model</label>
                                    <input id="model-{{ $profile->id }}" name="model" type="text" required maxlength="200" value="{{ $profile->model }}" class="input-mono">
                                </div>

                                <button class="btn-secondary" type="submit">Simpan perubahan</button>
                            </form>
                        </details>
                    </article>
                @empty
                    <div class="empty-profile">
                        <svg width="48" height="48" viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M6 14h5l6 6h14l6-6h5M6 34h5l6-6h14l6 6h5"/>
                            <rect x="15" y="11" width="18" height="26" rx="4" fill="var(--surface)"/>
                            <path d="M15 24h18m-13-6h2m-2 12h2"/>
                            <circle cx="28" cy="18" r="1"/><circle cx="28" cy="30" r="1"/>
                        </svg>
                        <h3>Belum ada koneksi</h3>
                        <p>Isi formulir Koneksi baru. Setelah disimpan, koneksi akan muncul di sini.</p>
                    </div>
                @endforelse
            </section>
        </div>

        <section id="integrasi" class="settings-card">
            <header class="card-head">
                <h2>Integrasi Web Search</h2>
                <p>Opsional. Tanpa API key, agen memakai <code>vulnx</code> lokal. Kosongkan kolom untuk mempertahankan kunci tersimpan.</p>
            </header>

            <form method="POST" action="{{ route('integrations.update') }}" class="profile-form">
                @csrf
                @method('PUT')

                <div class="field">
                    <label for="ws-provider">Provider prioritas</label>
                    <select id="ws-provider" name="web_search_provider">
                        @foreach(['auto' => 'Otomatis', 'exa' => 'Exa', 'perplexity' => 'Perplexity', 'tavily' => 'Tavily', 'brave' => 'Brave Search'] as $val => $lbl)
                            <option value="{{ $val }}" @selected(($integration->web_search_provider ?? 'auto') === $val)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>

                @foreach([
                    ['id' => 'exa-key', 'name' => 'exa_api_key', 'label' => 'Exa', 'has' => $integration->has_exa ?? false],
                    ['id' => 'pplx-key', 'name' => 'perplexity_api_key', 'label' => 'Perplexity', 'has' => $integration->has_perplexity ?? false],
                    ['id' => 'tavily-key', 'name' => 'tavily_api_key', 'label' => 'Tavily', 'has' => $integration->has_tavily ?? false],
                    ['id' => 'brave-key', 'name' => 'brave_api_key', 'label' => 'Brave Search', 'has' => $integration->has_brave ?? false],
                ] as $keyField)
                    <div class="field">
                        <label for="{{ $keyField['id'] }}">{{ $keyField['label'] }} <span class="key-tag">{{ $keyField['has'] ? 'Tersimpan' : 'Kosong' }}</span></label>
                        <div class="input-wrapper">
                            <input id="{{ $keyField['id'] }}" name="{{ $keyField['name'] }}" type="password" autocomplete="new-password" maxlength="4096" placeholder="{{ $keyField['has'] ? 'Kosongkan jika tidak diubah' : 'Masukkan API key' }}" class="has-trailing-btn">
                            <button type="button" class="password-toggle-btn" data-password-toggle aria-label="Tampilkan {{ $keyField['label'] }}">
                                <svg data-eye-show width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                <svg data-eye-hide width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display: none;" aria-hidden="true"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"></path><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"></path><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"></path><line x1="2" y1="2" x2="22" y2="22"></line></svg>
                            </button>
                        </div>
                    </div>
                @endforeach

                <button class="btn-primary" type="submit">Simpan integrasi</button>
            </form>
        </section>
    </div>
</x-layout>
