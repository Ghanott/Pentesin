<section class="scan-launch" aria-labelledby="new-scan-title">
    <div class="launch-main">
        <header class="launch-section-heading">
            <h2 id="new-scan-title">Pemindaian baru</h2>
            <p class="launch-section-desc">Konfigurasi target dan parameter pengujian.</p>
        </header>

        <form method="POST" action="{{ route('scans.store') }}" class="scan-form-content">
            @csrf

            <div class="field">
                <label for="target">Target pengujian</label>
                <input
                    id="target"
                    name="target"
                    type="text"
                    required
                    maxlength="2048"
                    placeholder="https://target.com"
                    value="{{ old('target') }}"
                    autocomplete="off"
                    spellcheck="false"
                    class="input-mono"
                >
                <p class="field-hint">Domain, URL, atau alamat IP yang diizinkan untuk diuji.</p>
            </div>

            <div class="field">
                <div class="label-row">
                    <label for="instruction">Instruksi pengujian</label>
                    <span class="label-optional">Opsional</span>
                </div>
                <textarea
                    id="instruction"
                    name="instruction"
                    rows="4"
                    maxlength="10000"
                    placeholder="Jelaskan fokus pengujian, area yang dikecualikan, dan batasan yang harus dipatuhi."
                >{{ old('instruction') }}</textarea>
            </div>

            <div class="field">
                <label id="mode-label">Kedalaman pengujian</label>
                <div class="mode-cards" role="group" aria-labelledby="mode-label">
                    <button type="button" class="mode-card-btn" data-mode-card="standard" aria-pressed="{{ old('mode', 'standard') === 'standard' ? 'true' : 'false' }}">
                        <span class="mode-card-title">Standar</span>
                        <span class="mode-card-desc">Asesmen black-box seimbang dan terukur</span>
                    </button>
                    <button type="button" class="mode-card-btn" data-mode-card="deep" aria-pressed="{{ old('mode', 'standard') === 'deep' ? 'true' : 'false' }}">
                        <span class="mode-card-title">Mendalam</span>
                        <span class="mode-card-desc">Eksplorasi luas dengan pelacakan work-plan</span>
                    </button>
                </div>
                <input type="hidden" id="mode" name="mode" value="{{ in_array(old('mode', 'standard'), ['standard', 'deep'], true) ? old('mode', 'standard') : 'standard' }}">
            </div>

            <div class="field-grid">
                <div class="field">
                    <label for="profile">Profil model</label>
                    <select id="profile" name="llm_profile_id" required>
                        <option value="">Pilih profil model</option>
                        @foreach($profiles as $profile)
                            <option value="{{ $profile->id }}" @selected((string) old('llm_profile_id') === (string) $profile->id)>{{ $profile->name }} · {{ $profile->model }}</option>
                        @endforeach
                    </select>
                    <p class="field-hint">Kelola koneksi di <a href="{{ route('settings') }}">pengaturan</a>.</p>
                </div>

                <div class="field">
                    <label for="noise-profile">Profil kecepatan / Noise Governor</label>
                    <select id="noise-profile" name="noise_profile">
                        @foreach(['off' => 'Off — Kecepatan penuh (default)', 'aggressive' => 'Aggressive — 20 req/s per host', 'balanced' => 'Balanced — 5 req/s per host', 'quiet' => 'Quiet — 2 req/s (ramah WAF)'] as $val => $lbl)
                            <option value="{{ $val }}" @selected(old('noise_profile', 'off') === $val)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                    <p class="field-hint">Pilih profil rate-limit jika target memiliki WAF ketat.</p>
                </div>
            </div>

            <div class="option-group">
                <div class="option-row">
                    <div class="option-row-text">
                        <label for="context-mode">Context Mode <span class="tag">Eksperimental</span></label>
                        <p>Pemrosesan output melalui MCP di sandbox scan. Berlaku hanya untuk operasi yang memakai Context Mode.</p>
                    </div>
                    <label class="switch" for="context-mode" aria-label="Aktifkan Context Mode">
                        <input id="context-mode" type="checkbox" name="context_mode" value="1" @checked(old('context_mode'))>
                        <span class="switch-track"></span>
                    </label>
                </div>

                <div class="option-row">
                    <div class="option-row-text">
                        <label for="smart-recon">Smart Recon <span class="tag">Eksperimental</span></label>
                        <p>Kelompokkan pola URL dan ringkas output scanner. Ringkasan bisa melewatkan detail dan bukan bukti coverage.</p>
                    </div>
                    <label class="switch" for="smart-recon" aria-label="Aktifkan Smart Recon">
                        <input id="smart-recon" type="checkbox" name="smart_recon" value="1" @checked(old('smart_recon'))>
                        <span class="switch-track"></span>
                    </label>
                </div>
            </div>

            <details class="profile-edit" style="margin-top: 0; padding-top: 12px;">
                <summary>Kredensial autentikasi uji (opsional)</summary>
                <div class="field" style="margin-top: 12px;">
                    <label for="auth-credentials">Daftar token atau cookie sesi</label>
                    <textarea
                        id="auth-credentials"
                        name="auth_credentials_raw"
                        rows="3"
                        maxlength="10000"
                        placeholder="user_a=Bearer token_anda&#10;user_b=Cookie: session=abc"
                        class="input-mono"
                    >{{ old('auth_credentials_raw') }}</textarea>
                    <p class="field-hint">Satu baris per akun uji. Disimpan terenkripsi untuk pengujian kontrol akses (IDOR/BOLA).</p>
                </div>
            </details>

            @if($profiles->isEmpty())
                <p class="form-warning">Belum ada profil model aktif. Tambahkan <a href="{{ route('settings') }}">profil model</a> sebelum memulai.</p>
            @endif

            <footer class="launch-submit">
                <p class="submit-note">Pemindaian berjalan di sandbox terisolasi.</p>
                <button class="btn-primary" type="submit" @disabled($profiles->isEmpty())>Mulai pemindaian</button>
            </footer>
        </form>
    </div>

    <aside class="launch-guide" aria-label="Panduan pemindaian">
        <h2>Sebelum memulai</h2>

        <div class="guide-steps">
            <section>
                <h3>Pastikan izin pengujian</h3>
                <p>Masukkan hanya target yang termasuk dalam ruang lingkup izin Anda.</p>
            </section>

            <section>
                <h3>Tulis batasan dengan jelas</h3>
                <p>Sebutkan label atau peran akun uji, endpoint yang dikecualikan, dan tindakan yang tidak diperbolehkan.</p>
            </section>

            <section>
                <h3>Pantau pekerjaan agent</h3>
                <p>Buka console agent untuk membaca aktivitas dan mengirim arahan selama pemindaian.</p>
            </section>
        </div>

        <p class="guide-note">Satu pemindaian aktif. Pemindaian berikutnya menunggu di antrean.</p>
    </aside>
</section>
