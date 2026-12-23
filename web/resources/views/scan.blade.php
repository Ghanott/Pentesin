<x-layout title="Detail Pemindaian">
    <div id="scan-workspace" class="scan-detail" data-feed="{{ route('scans.feed', $scan) }}" data-messages="{{ route('scans.messages', $scan) }}" data-status="{{ $scan->status }}">
        <header class="detail-head">
            <div class="detail-head-main">
                <a class="back-link" href="{{ route('scans.history') }}">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
                    <span>Riwayat pemindaian</span>
                </a>

                <h1 class="detail-target">{{ $scan->target ?: 'Tes koneksi LLM' }}</h1>

                <div class="detail-meta">
                    <span class="status-badge" id="scan-status" data-status="{{ $scan->status }}">
                        <span class="status-dot" aria-hidden="true"></span>
                        <span id="scan-status-label">{{ ['queued'=>'Antrean','running'=>'Berjalan','completed'=>'Selesai','stopped'=>'Dihentikan','failed'=>'Gagal','interrupted'=>'Terputus'][$scan->status] ?? $scan->status }}</span>
                    </span>
                    <span class="meta-chip">{{ ['quick'=>'Cepat','standard'=>'Standar','deep'=>'Mendalam'][$scan->mode] ?? ($scan->mode ?? 'model test') }}</span>
                    @if($scan->context_mode || $scan->smart_recon)
                        <span class="meta-chip">Context Mode</span>
                    @endif
                    <span class="meta-time">{{ $scan->created_at->locale('id')->diffForHumans() }}</span>
                </div>
            </div>

            <div class="detail-head-actions">
                <div class="actions-main-row">
                    @php
                        $isScanActive = in_array($scan->status, ['queued', 'running'], true);
                        $hasReportButtons = ! $isScanActive && (
                            count(array_intersect($artifacts, ['penetration_test_report.md', 'vulnerabilities.json', 'coverage.json'])) > 0
                            || count($scan->findings ?? []) > 0
                            || in_array($scan->status, ['completed', 'stopped', 'interrupted', 'failed'], true)
                        );
                    @endphp
                    <div id="scan-artifacts" class="report-row" aria-label="Laporan pemindaian">
                        @if($hasReportButtons)
                            <a class="report-btn is-pdf" href="{{ route('scans.report', $scan) }}" target="_blank" rel="noopener" title="Lihat dan cetak Laporan Pentest PDF (Standar HackerOne / PTES)">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                                <span>Laporan PDF</span>
                            </a>
                            <a class="report-btn is-va" href="{{ route('scans.va-report', $scan) }}" target="_blank" rel="noopener" title="Lihat dan cetak Laporan Vulnerability Assessment PDF (Matriks Pengujian & Status Aman/Rentan)">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><path d="m9 12 2 2 4-4"></path></svg>
                                <span>Vuln Report PDF</span>
                            </a>
                        @endif
                    </div>

                    @if(in_array($scan->status, ['queued', 'running']))
                        <form method="POST" action="{{ route('scans.stop', $scan) }}" data-confirm="Hentikan pemindaian ini? Sandbox akan dibersihkan sebelum status dihentikan.">
                            @csrf
                            <button type="submit" class="btn-row is-danger">Hentikan pemindaian</button>
                        </form>
                    @endif
                </div>

                @php
                    $tokens = (int) ($scan->total_tokens ?: ($scan->llm_usage['total_tokens'] ?? 0));
                    $inTokens = (int) ($scan->llm_usage['input_tokens'] ?? 0);
                    $outTokens = (int) ($scan->llm_usage['output_tokens'] ?? 0);
                    $tokenTooltip = 'Total token LLM: ' . number_format($tokens, 0, ',', '.') . ($inTokens || $outTokens ? ' (Input: ' . number_format($inTokens, 0, ',', '.') . ' · Output: ' . number_format($outTokens, 0, ',', '.') . ')' : '');
                @endphp
                <div class="actions-sub-row" aria-label="Ringkasan penggunaan token AI">
                    <button type="button" id="scan-tokens-badge" class="token-usage-badge" aria-label="Penggunaan token LLM — klik untuk menyalin rincian" title="{{ $tokenTooltip }} — Klik untuk menyalin" @if($tokens === 0 && !in_array($scan->status, ['running', 'completed', 'stopped'])) style="display: none;" @endif>
                        <span class="token-main">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                            <span id="scan-tokens-val">{{ number_format($tokens, 0, ',', '.') }}</span>
                            <span class="token-usage-label">Token</span>
                        </span>
                        <span class="token-divider" aria-hidden="true"></span>
                        <span class="token-breakdown">
                            <span class="token-io" title="Input tokens (prompt & context)">
                                <span class="io-label">In</span>
                                <span id="scan-tokens-in" class="io-val">{{ number_format($inTokens, 0, ',', '.') }}</span>
                            </span>
                            <span class="io-sep" aria-hidden="true">·</span>
                            <span class="token-io" title="Output tokens (generasi & tool calls)">
                                <span class="io-label">Out</span>
                                <span id="scan-tokens-out" class="io-val">{{ number_format($outTokens, 0, ',', '.') }}</span>
                            </span>
                        </span>
                    </button>
                </div>
            </div>
        </header>

        <p id="connection-status" class="conn-line" role="status">Menghubungkan ke aktivitas runner…</p>
        <div id="scan-error" class="notice error" role="alert" hidden></div>

        <div class="detail-grid">
            <section id="graph-card" class="graph-card" aria-labelledby="graph-title">
                <header class="graph-card-head">
                    <h2 id="graph-title">Peta <em>agen</em></h2>
                    <div class="graph-controls">
                        <button type="button" class="icon-btn" id="graph-fit" aria-label="Tampilkan seluruh peta" title="Tampilkan seluruh peta">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8V5a2 2 0 0 1 2-2h3"></path><path d="M21 8V5a2 2 0 0 0-2-2h-3"></path><path d="M3 16v3a2 2 0 0 0 2 2h3"></path><path d="M21 16v3a2 2 0 0 1-2 2h-3"></path></svg>
                        </button>
                        <span id="graph-scale">100%</span>
                        <button type="button" class="icon-btn" id="graph-zoom-in" aria-label="Perbesar peta" title="Perbesar">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                        </button>
                        <button type="button" class="icon-btn" id="graph-zoom-out" aria-label="Perkecil peta" title="Perkecil">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                        </button>
                        <button type="button" class="icon-btn" id="graph-expand" aria-label="Perluas peta agen" aria-pressed="false" title="Layar penuh">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 3 21 3 21 9"></polyline><polyline points="9 21 3 21 3 15"></polyline><line x1="21" y1="3" x2="14" y2="10"></line><line x1="3" y1="21" x2="10" y2="14"></line></svg>
                        </button>
                    </div>
                </header>

                <div class="graph-stage">
                    <div id="agent-graph" aria-label="Peta hubungan agen"></div>
                    <div class="graph-empty" id="graph-empty">
                        <img src="{{ asset('pentesin-mark.svg') }}" width="46" height="46" alt="">
                        <h3>Menunggu agen pertama</h3>
                        <p>Peta muncul setelah runner memulai pengujian.</p>
                    </div>
                </div>

                <footer class="graph-legend">
                    <span><i class="legend-marker running"></i>Berjalan</span>
                    <span><i class="legend-marker waiting"></i>Menunggu</span>
                    <span><i class="legend-marker completed"></i>Selesai</span>
                    <span><i class="legend-marker failed"></i>Gagal</span>
                    <span class="graph-tip">Pilih agen untuk melihat aktivitas</span>
                </footer>
            </section>

            <aside class="detail-side">
                <section class="side-card">
                    <h2>Ringkasan</h2>
                    <dl class="stat-list">
                        <div class="stat-row"><dt>Agent</dt><dd id="agent-count">0</dd></div>
                        <div class="stat-row"><dt>Temuan</dt><dd id="finding-count">0</dd></div>
                        <div class="stat-row"><dt>Token</dt><dd id="side-token-count">{{ number_format($tokens, 0, ',', '.') }}</dd></div>
                        <div class="stat-row"><dt>Tahap</dt><dd id="scan-phase">{{ $scan->phase ?: 'Menunggu runner' }}</dd></div>
                    </dl>
                </section>

                <section class="side-card">
                    <h2>Instruksi</h2>
                    <p class="side-instruction">{{ $scan->instruction ?: 'Tidak ada instruksi tambahan.' }}</p>
                </section>

                <section class="side-card">
                    <header class="side-card-head">
                        <h2>Daftar agent</h2>
                        <span class="side-count" id="agent-list-count">0</span>
                    </header>
                    <div id="agent-list" class="agent-list">
                        <p class="side-empty">Belum ada agent.</p>
                    </div>
                </section>
            </aside>
        </div>

        <section class="findings-section">
            <div class="section-head-bar">
                <header class="section-head">
                    <h2>Temuan kerentanan</h2>
                    <p>Kandidat ditampilkan setelah dilaporkan oleh engine. Daftar kosong bukan berarti target aman.</p>
                </header>
                <div class="filter-pills" id="finding-severity-filters" role="group" aria-label="Filter keparahan temuan">
                    <button type="button" class="filter-pill is-active" data-severity-filter="all">Semua</button>
                    <button type="button" class="filter-pill" data-severity-filter="critical">Kritis</button>
                    <button type="button" class="filter-pill" data-severity-filter="high">Tinggi</button>
                    <button type="button" class="filter-pill" data-severity-filter="medium">Sedang</button>
                    <button type="button" class="filter-pill" data-severity-filter="low">Rendah</button>
                </div>
            </div>
            <div id="findings" class="findings-list">
                <div class="empty-findings">
                    <h3>Belum ada temuan</h3>
                    <p>Temuan akan muncul di sini saat agent melaporkannya.</p>
                </div>
            </div>
        </section>

        <div id="model-test-result" class="test-result-card" hidden>
            <h2>Hasil tes model</h2>
            <div class="test-grid">
                <div><span class="test-label">Koneksi</span><strong data-test="connection">—</strong></div>
                <div><span class="test-label">Latensi</span><strong data-test="latency_ms">—</strong></div>
            </div>
            <p data-test="error" role="status"></p>
        </div>
    </div>

    <dialog id="agent-modal" class="agent-modal" aria-labelledby="agent-modal-title">
        <header class="modal-heading">
            <div class="modal-title-group">
                <h2 id="agent-modal-title">Aktivitas agent</h2>
                <span class="agent-modal-badge" id="agent-modal-status"></span>
            </div>
            <button type="button" class="icon-btn modal-close" data-close-dialog aria-label="Tutup aktivitas agent">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </header>
        <div class="terminal-toolbar">
            <span class="console-channel"><span class="console-dot" aria-hidden="true"></span>Aktivitas langsung</span>
            <button type="button" class="text-button" id="scroll-latest">Aktivitas terbaru</button>
        </div>
        <div id="agent-transcript" class="transcript" tabindex="0" aria-label="Riwayat aktivitas agent"></div>
        <footer class="chat-footer">
            <form id="agent-message-form">
                <div class="composer-heading">
                    <label for="agent-message">Instruksi untuk agent</label>
                    <span id="message-shortcuts" class="composer-shortcuts"><kbd>Enter</kbd> kirim · <kbd>Shift + Enter</kbd> baris baru</span>
                </div>
                <div class="chat-input"><textarea id="agent-message" name="message" maxlength="4000" rows="2" required aria-describedby="message-shortcuts message-status" placeholder="Tanya hasil, arahkan pengujian, atau beri konteks tambahan…"></textarea></div>
                <p id="message-status" class="muted" role="status">Pesan diteruskan ke mailbox agent.</p>
            </form>
        </footer>
    </dialog>

    <dialog id="finding-modal" class="finding-modal" aria-labelledby="finding-modal-title">
        <header class="modal-heading">
            <div class="modal-title-group">
                <h2 id="finding-modal-title"></h2>
            </div>
            <button type="button" class="icon-btn modal-close" data-close-dialog aria-label="Tutup laporan">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </header>
        <div id="finding-detail" class="finding-detail"></div>
    </dialog>
</x-layout>
