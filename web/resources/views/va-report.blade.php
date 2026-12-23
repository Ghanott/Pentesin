@php
    $isEn = ($lang ?? 'id') === 'en';
    $reportId = 'VA-' . strtoupper(substr(md5((string) $scan->id . ($scan->target ?? '')), 0, 8));
    $parsedHost = parse_url($scan->target ?? '', PHP_URL_HOST) ?: ($scan->target ?? ($isEn ? 'Unknown Target' : 'Target Tidak Diketahui'));
    $rawScopeTargets = is_array($coverage['scope']['targets'] ?? null) ? $coverage['scope']['targets'] : [];
    $scopeTargetList = [];
    foreach ($rawScopeTargets as $item) {
        if (is_string($item) && trim($item) !== '') {
            $scopeTargetList[] = trim($item);
        } elseif (is_array($item)) {
            $val = $item['original'] ?? ($item['details']['target_url'] ?? ($item['value'] ?? ''));
            if (is_string($val) && trim($val) !== '') {
                $scopeTargetList[] = trim($val);
            }
        }
    }
    $scopeTargets = ! empty($scopeTargetList)
        ? implode(', ', array_values(array_unique($scopeTargetList)))
        : ($scan->target ?? '—');

    $started = $scan->started_at ?? $scan->created_at;
    $finished = $scan->finished_at;
    $durationStr = '—';
    if ($started && $finished) {
        $secs = max(1, (int) $started->diffInSeconds($finished));
        $mins = intdiv($secs, 60);
        $rem = $secs % 60;
        $durationStr = $mins > 0 ? "{$mins}m {$rem}s" : "{$rem}s";
    }

    $modeLabel = match (strtolower((string) ($scan->mode ?? 'standard'))) {
        'deep' => $isEn ? 'Deep' : 'Mendalam',
        'quick' => $isEn ? 'Quick' : 'Cepat',
        default => $isEn ? 'Standard' : 'Standar',
    };
    $statusLabel = match (strtolower((string) ($scan->status ?? 'unknown'))) {
        'completed' => $isEn ? 'Completed' : 'Selesai',
        'running' => $isEn ? 'Running' : 'Berjalan',
        'queued' => $isEn ? 'Queued' : 'Antrean',
        'stopped' => $isEn ? 'Stopped' : 'Dihentikan',
        'failed' => $isEn ? 'Failed' : 'Gagal',
        'interrupted' => $isEn ? 'Interrupted' : 'Terputus',
        default => strtoupper((string) ($scan->status ?? 'unknown')),
    };
    $sevLabels = $isEn
        ? ['critical' => 'Critical', 'high' => 'High', 'medium' => 'Medium', 'low' => 'Low', 'info' => 'Informational', 'none' => 'None']
        : ['critical' => 'Kritis', 'high' => 'Tinggi', 'medium' => 'Sedang', 'low' => 'Rendah', 'info' => 'Informasional', 'none' => 'Tidak ada'];
    $confidenceLabels = $isEn
        ? ['high' => 'High confidence', 'medium' => 'Medium confidence', 'low' => 'Low confidence', 'confirmed' => 'Confirmed']
        : ['high' => 'Keyakinan tinggi', 'medium' => 'Keyakinan sedang', 'low' => 'Keyakinan rendah', 'confirmed' => 'Terkonfirmasi'];
    $effortLabels = $isEn
        ? ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High']
        : ['low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi'];

    $sevCounts = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0];
    foreach ($findings as $f) {
        $s = strtolower((string) ($f['severity'] ?? 'info'));
        if (array_key_exists($s, $sevCounts)) {
            $sevCounts[$s]++;
        }
    }

    $totalTested = max(0, (int) ($outcomes['total_tested'] ?? count($entries)));
    $noIssueCount = max(0, (int) ($outcomes['no_issue_found'] ?? 0));
    $ruledOutCount = max(0, (int) ($outcomes['ruled_out'] ?? 0));
    $naCount = max(0, (int) ($outcomes['not_applicable'] ?? 0));
    $safeTotal = $noIssueCount + $ruledOutCount;
    $reportedTotal = max(0, (int) ($outcomes['reported'] ?? 0));
    $followUpTotal = max(0, (int) ($outcomes['needs_follow_up'] ?? 0));
    $applicableTotal = max(0, $totalTested - $naCount);
    $gapCount = count($gaps ?? []);
    $isComplete = (bool) ($completeness['complete'] ?? false);
    $caveats = is_array($completeness['caveats'] ?? null)
        ? array_values(array_filter($completeness['caveats'], 'is_string'))
        : [];

    $pct = fn (int $n): float => $totalTested > 0 ? round(($n / $totalTested) * 100, 1) : 0.0;
    $applicablePct = fn (int $n): float => $applicableTotal > 0 ? round(($n / $applicableTotal) * 100, 1) : 0.0;

    // Escape first, then format simple inline markdown (`code` and **bold**) safely.
    $renderInline = function (string $raw): string {
        $escaped = e($raw);
        $escaped = (string) preg_replace('/\*\*`([^`\r\n]+)`\*\*/', '<strong><code>$1</code></strong>', $escaped);
        $escaped = (string) preg_replace('/\*\*([^*\r\n]+)\*\*/', '<strong>$1</strong>', $escaped);
        $escaped = (string) preg_replace('/`([^`\r\n]+)`/', '<code>$1</code>', $escaped);

        return $escaped;
    };

    $firstRemediation = function (mixed $value): string {
        $text = trim(is_string($value) ? $value : '');
        if ($text === '') {
            return '';
        }
        $lines = preg_split('/\r?\n/', $text) ?: [];
        $first = trim((string) ($lines[0] ?? ''));
        $first = (string) preg_replace('/^\s*\d+[.)]\s*/', '', $first);

        return mb_strlen($first) > 220 ? mb_substr($first, 0, 217) . '…' : $first;
    };

    $formatCvss = function (array $f): string {
        $val = $f['cvss'] ?? $f['cvss_score'] ?? null;
        if (is_numeric($val)) {
            return number_format((float) $val, 1);
        }

        return is_string($val) && trim($val) !== '' ? trim($val) : '—';
    };

    $highestSeverity = 'none';
    foreach (['critical', 'high', 'medium', 'low', 'info'] as $lvl) {
        if ($sevCounts[$lvl] > 0) {
            $highestSeverity = $lvl;
            break;
        }
    }

    if ($reportedTotal > 0 || count($findings) > 0) {
        $postureClass = 'posture-vuln';
        $postureTitle = $isEn
            ? 'Reportable Vulnerabilities Identified Within Assessed Scope'
            : 'Kerentanan Teridentifikasi pada Cakupan Pengujian';
        $postureDesc = $isEn
            ? count($findings) . " confirmed finding(s) were documented (highest severity: {$sevLabels[$highestSeverity]}). {$reportedTotal} check(s) flagged issues, {$safeTotal} applicable check(s) showed no reportable issue, {$followUpTotal} require follow-up, and {$naCount} were marked not applicable."
            : count($findings) . " temuan terkonfirmasi tercatat (tingkat keparahan tertinggi: {$sevLabels[$highestSeverity]}). Dari {$applicableTotal} pemeriksaan relevan, {$reportedTotal} mengindikasikan kerentanan, {$safeTotal} tidak menunjukkan celah, {$followUpTotal} memerlukan tindak lanjut, dan {$naCount} tidak berlaku (N/A).";
    } elseif ($followUpTotal > 0 || $gapCount > 0 || ! $isComplete) {
        $postureClass = 'posture-partial';
        $postureTitle = $isEn
            ? 'Assessment Partially Verified — Follow-Up Required'
            : 'Asesmen Terverifikasi Sebagian — Perlu Tindak Lanjut';
        $postureDesc = $isEn
            ? "No reportable vulnerabilities were confirmed in completed checks ({$safeTotal} clear, {$naCount} N/A). However, {$followUpTotal} check(s) require follow-up and {$gapCount} coverage gap(s) remain open."
            : "Belum ditemukan kerentanan yang dapat dilaporkan pada pemeriksaan selesai ({$safeTotal} tanpa celah, {$naCount} N/A). Namun, masih terdapat {$followUpTotal} pemeriksaan perlu tindak lanjut dan {$gapCount} kesenjangan cakupan.";
    } else {
        $postureClass = 'posture-safe';
        $postureTitle = $isEn
            ? 'No Vulnerabilities Confirmed Across Tested Checks'
            : 'Tidak Ditemukan Kerentanan pada Skenario Teruji';
        $postureDesc = $isEn
            ? "All {$safeTotal} applicable security checks completed without reportable vulnerabilities ({$naCount} marked N/A)."
            : "Seluruh {$safeTotal} pemeriksaan keamanan yang relevan selesai tanpa temuan kerentanan yang dapat dilaporkan ({$naCount} ditandai tidak berlaku / N/A).";
    }

    $outcomeMeta = function (string $outcome) use ($isEn): array {
        return match ($outcome) {
            'reported' => [
                'label' => $isEn ? 'VULNERABLE' : 'RENTAN',
                'sub' => $isEn ? 'Confirmed issue' : 'Temuan dilaporkan',
                'badge' => 'badge-vuln',
                'row' => 'row-vuln',
                'group' => 'vuln',
            ],
            'no_issue_found' => [
                'label' => $isEn ? 'SAFE · NO ISSUE' : 'AMAN · BERSIH',
                'sub' => $isEn ? 'No issue found in test' : 'Tidak ditemukan celah',
                'badge' => 'badge-safe',
                'row' => 'row-safe',
                'group' => 'safe',
            ],
            'ruled_out' => [
                'label' => $isEn ? 'SAFE · RULED OUT' : 'AMAN · DIELIMINASI',
                'sub' => $isEn ? 'False positive / mitigated' : 'Bukan kerentanan / termitigasi',
                'badge' => 'badge-safe',
                'row' => 'row-safe',
                'group' => 'safe',
            ],
            'not_applicable' => [
                'label' => $isEn ? 'N/A' : 'TIDAK BERLAKU',
                'sub' => $isEn ? 'Not applicable' : 'Tidak relevan',
                'badge' => 'badge-na',
                'row' => 'row-na',
                'group' => 'other',
            ],
            'needs_follow_up' => [
                'label' => $isEn ? 'FOLLOW-UP' : 'TINDAK LANJUT',
                'sub' => $isEn ? 'Needs deeper verification' : 'Perlu verifikasi lanjut',
                'badge' => 'badge-followup',
                'row' => 'row-followup',
                'group' => 'other',
            ],
            default => [
                'label' => strtoupper($outcome ?: ($isEn ? 'UNKNOWN' : 'TIDAK DIKETAHUI')),
                'sub' => '',
                'badge' => 'badge-na',
                'row' => 'row-na',
                'group' => 'other',
            ],
        };
    };

    $sourceLabel = function (string $source) use ($isEn): string {
        return match ($source) {
            'coverage' => $isEn ? 'Coverage ledger' : 'Catatan cakupan',
            'agent_reported', 'self_report' => $isEn ? 'Agent record' : 'Catatan agen',
            'legacy_findings' => $isEn ? 'Legacy fallback' : 'Data scan lama',
            default => ucfirst(str_replace('_', ' ', $source)),
        };
    };

    $gapKindLabel = function (string $kind) use ($isEn): string {
        return match ($kind) {
            'needs_follow_up' => $isEn ? 'Follow-up' : 'Tindak lanjut',
            'unassessed_risk' => $isEn ? 'Unassessed' : 'Belum diuji',
            'unrecorded_risk_class' => $isEn ? 'Unrecorded class' : 'Kelas belum tercatat',
            'agent_recorded_no_coverage' => $isEn ? 'No coverage' : 'Tanpa catatan',
            'incomplete_run' => $isEn ? 'Incomplete' : 'Belum selesai',
            default => ucfirst(str_replace('_', ' ', $kind ?: 'gap')),
        };
    };

    $exitReasonLabel = function (string $reason) use ($isEn): string {
        return match ($reason) {
            'finished_by_tool' => $isEn ? 'Completed via finish tool' : 'Selesai melalui finish_scan',
            'max_turns' => $isEn ? 'Turn limit reached' : 'Batas giliran tercapai',
            'budget_exceeded' => $isEn ? 'Budget limit reached' : 'Batas anggaran tercapai',
            'rate_limited' => $isEn ? 'Rate limited by LLM provider' : 'Dibatasi laju oleh penyedia LLM',
            default => $reason,
        };
    };
@endphp
<!DOCTYPE html>
<html lang="{{ $isEn ? 'en' : 'id' }}" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-favicon />
    <title>{{ $isEn ? 'Vulnerability Assessment Report' : 'Laporan Vulnerability Assessment' }} — {{ $parsedHost }}</title>
    <script>
        (function () {
            try {
                var t = localStorage.getItem('pentesin-theme');
                if (t !== 'light' && t !== 'dark') {
                    t = 'light';
                }
                document.documentElement.dataset.theme = t;
            } catch (_) {
                document.documentElement.dataset.theme = 'light';
            }
        })();
    </script>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700|jetbrains-mono:400,500,600&display=swap" rel="stylesheet" />
    <style>
        :root,
        [data-theme='light'] {
            --font-sans: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            --font-mono: 'JetBrains Mono', ui-monospace, SFMono-Regular, Consolas, monospace;
            --c-ink: #10383a;
            --c-muted: #4b5553;
            --c-subtle: #686763;
            --c-border: #d6d5d1;
            --c-bg: #f6f3ec;
            --c-surface: #ffffff;
            --c-surface-alt: #fffcf6;
            --c-table-head: #10383a;
            --c-table-head-ink: #fffcf6;
            --c-accent: #b63e1d;
            --c-accent-soft: #fdf2ee;
            --c-brand: #ed572a;
            --c-brass: #94622e;
            --c-safe: #2a6c5f;
            --c-safe-bg: #eff7f4;
            --c-safe-border: #b7d7cc;
            --c-vuln: #b42318;
            --c-vuln-bg: #fef3f2;
            --c-vuln-border: #fecdca;
            --c-warn: #9a5b13;
            --c-warn-bg: #fff8eb;
            --c-warn-border: #f5d89e;
            --c-na: #4b5553;
            --c-na-bg: #f2f1ec;
            --c-na-border: #d6d5d1;
            --c-toolbar-bg: rgba(255, 252, 246, 0.94);
            --c-toolbar-border: #d6d5d1;
            --c-toolbar-btn-bg: #ffffff;
            --c-toolbar-btn-ink: #10383a;
            --c-row-vuln: #fffafa;
            --c-row-safe: #ffffff;
            --c-row-followup: #fffdf7;
            --c-row-na: #f9f8f4;
            --c-chip-bg: #f3f1eb;
            --c-code-bg: #f3f1eb;
            --c-code-ink: #10383a;
        }

        [data-theme='dark'] {
            --c-ink: #f8f7f4;
            --c-muted: #bebcb8;
            --c-subtle: #9da3a2;
            --c-border: #435659;
            --c-bg: #101e20;
            --c-surface: #182a2b;
            --c-surface-alt: #132325;
            --c-table-head: #0a373e;
            --c-table-head-ink: #f8f7f4;
            --c-accent: #ff9867;
            --c-accent-soft: rgba(255, 152, 103, 0.14);
            --c-brand: #ed572a;
            --c-brass: #e3ba81;
            --c-safe: #6fd3ae;
            --c-safe-bg: rgba(42, 108, 95, 0.24);
            --c-safe-border: rgba(111, 211, 174, 0.35);
            --c-vuln: #ff8c7a;
            --c-vuln-bg: rgba(180, 35, 24, 0.2);
            --c-vuln-border: rgba(255, 140, 122, 0.35);
            --c-warn: #f0c272;
            --c-warn-bg: rgba(148, 98, 46, 0.22);
            --c-warn-border: rgba(240, 194, 114, 0.38);
            --c-na: #bebcb8;
            --c-na-bg: #1f3335;
            --c-na-border: #435659;
            --c-toolbar-bg: rgba(16, 30, 32, 0.94);
            --c-toolbar-border: #435659;
            --c-toolbar-btn-bg: #182a2b;
            --c-toolbar-btn-ink: #f8f7f4;
            --c-row-vuln: rgba(180, 35, 24, 0.08);
            --c-row-safe: #182a2b;
            --c-row-followup: rgba(227, 186, 129, 0.07);
            --c-row-na: #142426;
            --c-chip-bg: #203638;
            --c-code-bg: #101e20;
            --c-code-ink: #f8f7f4;
        }

        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: var(--font-sans);
            color: var(--c-ink);
            background: var(--c-bg);
            font-size: 13px;
            line-height: 1.62;
            -webkit-font-smoothing: antialiased;
        }

        /* Sticky Toolbar */
        .report-toolbar {
            position: sticky;
            top: 0;
            z-index: 1000;
            background: var(--c-toolbar-bg);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid var(--c-toolbar-border);
            padding: 12px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }

        .toolbar-left, .toolbar-right {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn-toolbar {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            height: 36px;
            padding: 0 14px;
            border-radius: 8px;
            font-size: 12.5px;
            font-weight: 500;
            text-decoration: none;
            cursor: pointer;
            transition: border-color 0.15s ease, color 0.15s ease, filter 0.15s ease;
            border: 1px solid transparent;
            font-family: var(--font-sans);
            white-space: nowrap;
        }

        .btn-toolbar-back,
        .btn-toolbar-theme,
        .btn-toolbar-secondary {
            background: var(--c-toolbar-btn-bg);
            color: var(--c-toolbar-btn-ink);
            border-color: var(--c-border);
        }
        .btn-toolbar-back:hover,
        .btn-toolbar-theme:hover,
        .btn-toolbar-secondary:hover {
            border-color: var(--c-accent);
            color: var(--c-accent);
        }

        .btn-toolbar-print {
            background: var(--c-accent);
            color: #fffaf0;
            font-weight: 600;
        }
        [data-theme='dark'] .btn-toolbar-print {
            color: #25201a;
        }
        .btn-toolbar-print:hover {
            filter: brightness(1.06);
        }

        .lang-switch {
            display: inline-flex;
            background: var(--c-toolbar-btn-bg);
            border: 1px solid var(--c-border);
            border-radius: 8px;
            padding: 2px;
        }
        .lang-switch a {
            display: inline-flex;
            align-items: center;
            padding: 4px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 500;
            color: var(--c-muted);
            text-decoration: none;
        }
        .lang-switch a.active {
            background: var(--c-accent-soft);
            color: var(--c-accent);
            font-weight: 700;
        }
        .lang-switch a:hover:not(.active) {
            color: var(--c-ink);
        }

        .theme-icon-sun { display: none; }
        .theme-icon-moon { display: block; }
        [data-theme='dark'] .theme-icon-sun { display: block; }
        [data-theme='dark'] .theme-icon-moon { display: none; }

        /* Paper Container */
        .report-page-wrapper {
            max-width: 960px;
            margin: 28px auto 64px;
            background: var(--c-surface);
            border: 1px solid var(--c-border);
            border-radius: 10px;
            box-shadow: 0 18px 46px -18px rgba(10, 55, 62, 0.22);
            overflow: hidden;
        }

        .report-section {
            padding: 34px 44px;
        }

        .report-section + .report-section {
            border-top: 1px solid var(--c-border);
        }

        /* Cover Header */
        .va-header {
            background: #0a373e;
            color: #fffcf6;
            padding: 38px 44px 32px;
            border-bottom: 4px solid #ed572a;
        }

        .va-header-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 24px;
            flex-wrap: wrap;
        }

        .brand-mark {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            font-weight: 700;
            font-size: 16px;
            letter-spacing: -0.02em;
            color: #fffcf6;
        }

        .brand-dot {
            color: #ed572a;
        }

        .classification-pill {
            font-family: var(--font-mono);
            font-size: 10.5px;
            font-weight: 600;
            letter-spacing: 0.07em;
            color: #ffcf92;
            background: rgba(255, 207, 146, 0.12);
            border: 1px solid rgba(255, 207, 146, 0.35);
            padding: 4px 10px;
            border-radius: 999px;
            text-transform: uppercase;
        }

        .va-doc-subtitle {
            font-family: var(--font-mono);
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            color: #ffc27d;
            margin-bottom: 8px;
        }

        .va-doc-title {
            font-size: 28px;
            font-weight: 700;
            line-height: 1.22;
            color: #ffffff;
            letter-spacing: -0.02em;
            margin-bottom: 6px;
        }

        .va-doc-target {
            font-family: var(--font-mono);
            font-size: 13px;
            color: #d6e4e2;
            word-break: break-word;
            margin-bottom: 26px;
        }

        .meta-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 10px;
        }

        .meta-cell {
            background: rgba(16, 30, 32, 0.55);
            border: 1px solid rgba(255, 252, 246, 0.16);
            border-radius: 7px;
            padding: 10px 12px;
        }

        .meta-label {
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #b7cdca;
            margin-bottom: 3px;
        }

        .meta-value {
            font-family: var(--font-mono);
            font-size: 11.5px;
            font-weight: 600;
            color: #fffcf6;
            word-break: break-word;
            font-variant-numeric: tabular-nums;
        }

        /* Section Headings */
        .section-heading {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 12px;
            border-bottom: 2px solid var(--c-ink);
            padding-bottom: 9px;
            margin-bottom: 20px;
            break-after: avoid;
        }

        .section-heading h2 {
            font-size: 16.5px;
            font-weight: 700;
            color: var(--c-ink);
            letter-spacing: -0.015em;
        }

        .section-ref {
            font-family: var(--font-mono);
            font-size: 10.5px;
            font-weight: 600;
            color: var(--c-brass);
            text-transform: uppercase;
            letter-spacing: 0.06em;
            white-space: nowrap;
        }

        .section-lead {
            font-size: 12.5px;
            color: var(--c-muted);
            line-height: 1.62;
            margin-bottom: 16px;
        }

        /* Posture Banner */
        .posture-banner {
            border-radius: 8px;
            padding: 16px 18px;
            border: 1px solid;
            margin-bottom: 18px;
            display: flex;
            align-items: flex-start;
            gap: 13px;
            break-inside: avoid;
        }

        .posture-vuln { background: var(--c-vuln-bg); border-color: var(--c-vuln-border); }
        .posture-partial { background: var(--c-warn-bg); border-color: var(--c-warn-border); }
        .posture-safe { background: var(--c-safe-bg); border-color: var(--c-safe-border); }

        .posture-icon {
            width: 32px;
            height: 32px;
            border-radius: 7px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin-top: 2px;
            border: 1px solid;
        }
        .posture-vuln .posture-icon { color: var(--c-vuln); border-color: var(--c-vuln-border); background: var(--c-surface); }
        .posture-partial .posture-icon { color: var(--c-warn); border-color: var(--c-warn-border); background: var(--c-surface); }
        .posture-safe .posture-icon { color: var(--c-safe); border-color: var(--c-safe-border); background: var(--c-surface); }

        .posture-banner h3 {
            font-size: 14.5px;
            font-weight: 700;
            color: var(--c-ink);
            margin-bottom: 3px;
        }

        .posture-banner p {
            font-size: 12.5px;
            line-height: 1.58;
            color: var(--c-muted);
        }

        /* KPI Cards */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 16px;
        }

        .kpi-card {
            border: 1px solid var(--c-border);
            border-radius: 8px;
            padding: 13px 15px;
            background: var(--c-surface-alt);
            border-top: 3px solid var(--c-brass);
            break-inside: avoid;
        }
        .kpi-card.is-total { border-top-color: var(--c-ink); }
        .kpi-card.is-safe { border-top-color: var(--c-safe); background: var(--c-safe-bg); border-color: var(--c-safe-border); }
        .kpi-card.is-vuln { border-top-color: var(--c-vuln); background: var(--c-vuln-bg); border-color: var(--c-vuln-border); }
        .kpi-card.is-warn { border-top-color: var(--c-warn); background: var(--c-warn-bg); border-color: var(--c-warn-border); }

        .kpi-num {
            font-family: var(--font-mono);
            font-size: 25px;
            font-weight: 700;
            line-height: 1.15;
            color: var(--c-ink);
            font-variant-numeric: tabular-nums;
        }
        .kpi-card.is-safe .kpi-num { color: var(--c-safe); }
        .kpi-card.is-vuln .kpi-num { color: var(--c-vuln); }
        .kpi-card.is-warn .kpi-num { color: var(--c-warn); }

        .kpi-label {
            font-size: 11.5px;
            font-weight: 700;
            color: var(--c-ink);
            margin-top: 4px;
        }
        .kpi-sub {
            font-size: 11px;
            color: var(--c-subtle);
            margin-top: 2px;
            line-height: 1.4;
        }

        /* Severity Strip */
        .sev-summary-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 8px;
            margin-bottom: 16px;
        }

        .sev-box {
            border: 1px solid var(--c-border);
            border-radius: 7px;
            padding: 10px 12px;
            background: var(--c-surface-alt);
            display: flex;
            align-items: center;
            justify-content: space-between;
            break-inside: avoid;
        }
        .sev-box-label {
            font-size: 11px;
            font-weight: 600;
            color: var(--c-muted);
        }
        .sev-box-count {
            font-family: var(--font-mono);
            font-size: 16px;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            color: var(--c-ink);
        }
        .sev-box.is-critical { border-left: 3px solid #b42318; }
        .sev-box.is-high { border-left: 3px solid #c2410c; }
        .sev-box.is-medium { border-left: 3px solid #b45309; }
        .sev-box.is-low { border-left: 3px solid #1d4ed8; }
        .sev-box.is-info { border-left: 3px solid #686763; }

        /* Distribution Bar */
        .dist-card {
            border: 1px solid var(--c-border);
            border-radius: 8px;
            padding: 13px 16px;
            background: var(--c-surface-alt);
            margin-bottom: 16px;
            break-inside: avoid;
        }

        .dist-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 12px;
            font-weight: 600;
            color: var(--c-muted);
            margin-bottom: 9px;
            gap: 12px;
            flex-wrap: wrap;
        }

        .dist-bar {
            height: 9px;
            border-radius: 999px;
            background: var(--c-na-bg);
            border: 1px solid var(--c-border);
            overflow: hidden;
            display: flex;
            margin-bottom: 9px;
        }
        .dist-seg-safe { background: #2a6c5f; }
        .dist-seg-vuln { background: #b42318; }
        .dist-seg-follow { background: #b45309; }
        .dist-seg-na { background: #9ca3af; }

        .dist-legend {
            display: flex;
            flex-wrap: wrap;
            gap: 12px 16px;
            font-size: 11px;
            color: var(--c-muted);
            font-variant-numeric: tabular-nums;
        }

        .dist-legend-item {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            display: inline-block;
        }

        /* Notice / Caveats */
        .notice-box {
            border: 1px solid var(--c-border);
            background: var(--c-surface-alt);
            border-left: 4px solid var(--c-brass);
            border-radius: 6px;
            padding: 12px 15px;
            font-size: 12px;
            line-height: 1.58;
            color: var(--c-muted);
            break-inside: avoid;
        }
        .notice-box.is-warn {
            background: var(--c-warn-bg);
            border-color: var(--c-warn-border);
            border-left-color: var(--c-warn);
            color: var(--c-ink);
        }
        .notice-box ul {
            margin-top: 6px;
            padding-left: 18px;
        }

        /* Methodology & Criteria */
        .criteria-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .sub-title {
            font-size: 12.5px;
            font-weight: 700;
            color: var(--c-ink);
            margin-bottom: 8px;
        }

        .method-list {
            padding-left: 18px;
            font-size: 12px;
            color: var(--c-muted);
            line-height: 1.65;
        }
        .method-list li + li {
            margin-top: 5px;
        }
        .method-list strong {
            color: var(--c-ink);
        }

        /* Interactive Filter Bar */
        .matrix-controls {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 14px;
            background: var(--c-surface-alt);
            border: 1px solid var(--c-border);
            padding: 10px 12px;
            border-radius: 8px;
        }

        .filter-pills {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }

        .filter-pill {
            border: 1px solid var(--c-border);
            background: var(--c-surface);
            color: var(--c-muted);
            font-family: var(--font-sans);
            font-size: 11.5px;
            font-weight: 500;
            padding: 5px 11px;
            border-radius: 999px;
            cursor: pointer;
        }
        .filter-pill.active {
            background: var(--c-accent);
            color: #fffaf0;
            border-color: var(--c-accent);
            font-weight: 600;
        }
        [data-theme='dark'] .filter-pill.active {
            color: #25201a;
        }

        .matrix-search {
            border: 1px solid var(--c-border);
            background: var(--c-surface);
            border-radius: 6px;
            padding: 6px 10px;
            font-size: 12px;
            font-family: var(--font-sans);
            min-width: 220px;
            color: var(--c-ink);
        }

        /* Tables */
        .va-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
            border: 1px solid var(--c-border);
        }

        .va-table thead {
            display: table-header-group;
        }

        .va-table thead th {
            background: var(--c-table-head);
            color: var(--c-table-head-ink);
            text-align: left;
            font-weight: 600;
            font-size: 10.5px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 9px 11px;
            border-bottom: 1px solid var(--c-border);
        }

        .va-table tbody td {
            padding: 10px 11px;
            border-bottom: 1px solid var(--c-border);
            vertical-align: top;
            color: var(--c-ink);
        }

        .va-table tbody tr:last-child td {
            border-bottom: none;
        }

        .va-table tbody tr {
            break-inside: avoid;
        }

        .va-table tbody tr.row-vuln { background: var(--c-row-vuln); }
        .va-table tbody tr.row-safe { background: var(--c-row-safe); }
        .va-table tbody tr.row-followup { background: var(--c-row-followup); }
        .va-table tbody tr.row-na { background: var(--c-row-na); }

        .surface-name {
            font-family: var(--font-mono);
            font-size: 11px;
            font-weight: 600;
            color: var(--c-ink);
            word-break: break-word;
            margin-bottom: 3px;
        }

        .risk-area {
            font-size: 11.5px;
            color: var(--c-muted);
            font-weight: 500;
        }

        .outcome-badge {
            display: inline-block;
            font-family: var(--font-mono);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.03em;
            padding: 3px 8px;
            border-radius: 5px;
            border: 1px solid;
            white-space: nowrap;
        }
        .badge-vuln { background: var(--c-vuln-bg); color: var(--c-vuln); border-color: var(--c-vuln-border); }
        .badge-safe { background: var(--c-safe-bg); color: var(--c-safe); border-color: var(--c-safe-border); }
        .badge-followup { background: var(--c-warn-bg); color: var(--c-warn); border-color: var(--c-warn-border); }
        .badge-na { background: var(--c-na-bg); color: var(--c-na); border-color: var(--c-na-border); }
        .badge-pending { background: var(--c-na-bg); color: var(--c-na); border-color: var(--c-na-border); }
        .badge-progress { background: var(--c-accent-soft); color: var(--c-accent); border-color: var(--c-accent); }

        .outcome-sub {
            font-size: 10.5px;
            color: var(--c-subtle);
            margin-top: 3px;
        }

        .evidence-text {
            font-size: 11.5px;
            color: var(--c-muted);
            line-height: 1.56;
            overflow-wrap: break-word;
            word-break: normal;
        }
        .evidence-text strong {
            color: var(--c-ink);
            font-weight: 600;
        }
        .evidence-text code {
            font-family: var(--font-mono);
            font-size: 10.5px;
            background: var(--c-code-bg);
            border: 1px solid var(--c-border);
            color: var(--c-code-ink);
            border-radius: 4px;
            padding: 0 4px;
            overflow-wrap: anywhere;
        }

        .remed-note {
            margin-top: 5px;
            font-size: 11px;
            color: var(--c-muted);
            line-height: 1.5;
            border-left: 2px solid var(--c-brass);
            padding-left: 8px;
        }

        .history-chip {
            margin-top: 6px;
            font-family: var(--font-mono);
            font-size: 10px;
            color: var(--c-subtle);
            background: var(--c-chip-bg);
            padding: 2px 6px;
            border-radius: 4px;
            display: inline-block;
            word-break: break-word;
        }

        .agent-cell {
            font-family: var(--font-mono);
            font-size: 11px;
            color: var(--c-muted);
            font-variant-numeric: tabular-nums;
        }

        .source-tag {
            display: block;
            font-family: var(--font-sans);
            font-size: 10.5px;
            color: var(--c-subtle);
            margin-top: 2px;
        }

        .sev-pill {
            display: inline-block;
            font-family: var(--font-mono);
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            padding: 2px 7px;
            border-radius: 5px;
            color: #ffffff;
            white-space: nowrap;
        }
        .sev-critical { background: #b42318; }
        .sev-high { background: #c2410c; }
        .sev-medium { background: #b45309; }
        .sev-low { background: #1d4ed8; }
        .sev-info { background: #686763; }

        .skill-list {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-bottom: 18px;
        }

        .skill-chip {
            font-family: var(--font-mono);
            font-size: 11px;
            background: var(--c-chip-bg);
            border: 1px solid var(--c-border);
            color: var(--c-ink);
            padding: 3px 9px;
            border-radius: 5px;
        }

        .two-col-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .disclaimer-card {
            background: var(--c-surface-alt);
            border: 1px solid var(--c-border);
            border-radius: 8px;
            padding: 16px 20px;
            font-size: 11.5px;
            line-height: 1.68;
            color: var(--c-muted);
            break-inside: avoid;
        }
        .disclaimer-card strong {
            color: var(--c-ink);
        }

        .doc-footer-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            margin-top: 14px;
            padding-top: 14px;
            border-top: 1px solid var(--c-border);
            font-size: 11px;
            break-inside: avoid;
        }
        .doc-footer-label {
            color: var(--c-subtle);
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .doc-footer-value {
            font-family: var(--font-mono);
            color: var(--c-ink);
            font-weight: 600;
            margin-top: 2px;
        }

        @media screen and (max-width: 780px) {
            .report-toolbar { padding: 12px 16px; }
            .report-page-wrapper { margin: 12px; }
            .meta-grid, .kpi-grid, .two-col-grid, .criteria-grid, .doc-footer-grid { grid-template-columns: 1fr; }
            .sev-summary-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .report-section, .va-header { padding: 24px 18px; }
            .matrix-search { width: 100%; min-width: 0; }
            .va-table { display: block; overflow-x: auto; }
        }

        @media print {
            @page {
                size: A4 landscape;
                margin: 10mm 10mm;
            }

            :root, [data-theme='dark'], [data-theme='light'] {
                --c-ink: #10383a !important;
                --c-muted: #4b5553 !important;
                --c-subtle: #686763 !important;
                --c-border: #cbd5d1 !important;
                --c-bg: #ffffff !important;
                --c-surface: #ffffff !important;
                --c-surface-alt: #fafaf7 !important;
                --c-table-head: #10383a !important;
                --c-table-head-ink: #ffffff !important;
                --c-row-vuln: #fffafa !important;
                --c-row-safe: #ffffff !important;
                --c-row-followup: #fffdf7 !important;
                --c-row-na: #f6f6f3 !important;
                --c-safe: #2a6c5f !important;
                --c-safe-bg: #eff7f4 !important;
                --c-safe-border: #b7d7cc !important;
                --c-vuln: #b42318 !important;
                --c-vuln-bg: #fef3f2 !important;
                --c-vuln-border: #fecdca !important;
                --c-warn: #9a5b13 !important;
                --c-warn-bg: #fff8eb !important;
                --c-warn-border: #f5d89e !important;
                --c-chip-bg: #f3f1eb !important;
                --c-code-bg: #f3f1eb !important;
                --c-code-ink: #10383a !important;
            }

            body {
                background: #ffffff;
                color: #10383a;
                font-size: 9px;
                line-height: 1.42;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            .no-print { display: none !important; }
            .report-page-wrapper { margin: 0; max-width: none; box-shadow: none; border-radius: 0; border: none; }
            .report-section { padding: 14px 4px; }
            .report-section + .report-section { border-top: 1px solid var(--c-border); }
            .va-header { padding: 18px 20px; border-bottom-width: 3px; }
            .va-header-top { margin-bottom: 12px; }
            .va-doc-title { font-size: 22px; }
            .va-doc-target { margin-bottom: 14px; font-size: 11px; }
            .meta-grid { grid-template-columns: repeat(4, minmax(0, 1fr)) !important; gap: 8px; }
            .kpi-grid { grid-template-columns: repeat(4, minmax(0, 1fr)) !important; gap: 8px; margin-bottom: 10px; }
            .kpi-card { padding: 9px 11px; }
            .kpi-num { font-size: 19px; }
            .sev-summary-grid { grid-template-columns: repeat(5, minmax(0, 1fr)) !important; gap: 6px; margin-bottom: 10px; }
            .sev-box { padding: 6px 10px; }
            .sev-box-count { font-size: 13px; }
            .dist-card { padding: 9px 12px; margin-bottom: 10px; }
            .criteria-grid { grid-template-columns: 1.1fr 1fr !important; gap: 14px; break-inside: avoid; }
            .two-col-grid { grid-template-columns: 1.15fr 1fr !important; gap: 12px; }
            .doc-footer-grid { grid-template-columns: repeat(4, minmax(0, 1fr)) !important; }
            .section-heading { padding-bottom: 6px; margin-bottom: 10px; break-after: avoid; page-break-after: avoid; }
            .section-heading h2 { font-size: 13.5px; }
            .va-table { font-size: 8.4px; table-layout: fixed; }
            .va-table thead th { font-size: 7.8px; padding: 6px 7px; }
            .va-table tbody td { padding: 6px 7px; }
            .va-table tbody tr { display: table-row !important; break-inside: avoid; page-break-inside: avoid; }
            #va-matrix-table thead th:nth-child(1) { width: 28px !important; }
            #va-matrix-table thead th:nth-child(2) { width: 21% !important; }
            #va-matrix-table thead th:nth-child(3) { width: 108px !important; }
            #va-matrix-table thead th:nth-child(4) { width: auto !important; }
            #va-matrix-table thead th:nth-child(5) { width: 108px !important; }
            .evidence-text { font-size: 8.3px; line-height: 1.4; }
            .evidence-text code { font-size: 7.8px; padding: 0 3px; }
            .surface-name { font-size: 8.4px; }
            .risk-area { font-size: 8.1px; }
            .outcome-badge { font-size: 7.5px; padding: 2px 5px; }
            .outcome-sub, .source-tag, .history-chip { font-size: 7.4px; }
            .agent-cell { font-size: 8px; }
            .posture-banner { padding: 10px 13px; margin-bottom: 10px; }
            .criteria-table { break-inside: avoid; page-break-inside: avoid; }
            .findings-section-print, .section-break-print { break-before: page; page-break-before: always; }
        }
    </style>
</head>
<body>
    <div class="report-toolbar no-print">
        <div class="toolbar-left">
            <a class="btn-toolbar btn-toolbar-back" href="{{ route('scans.show', $scan) }}">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                <span>{{ $isEn ? 'Back to Scan' : 'Kembali ke Pemindaian' }}</span>
            </a>
            <a class="btn-toolbar btn-toolbar-secondary" href="{{ route('scans.report', ['scan' => $scan, 'lang' => $lang]) }}">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
                <span>{{ $isEn ? 'Pentest Report PDF' : 'Laporan Pentest PDF' }}</span>
            </a>
        </div>
        <div class="toolbar-right">
            <button type="button" id="report-theme-toggle" class="btn-toolbar btn-toolbar-theme" aria-label="{{ $isEn ? 'Toggle light or dark theme' : 'Ganti tema gelap atau terang' }}">
                <svg class="theme-icon-sun" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="5"></circle><line x1="12" y1="1" x2="12" y2="3"></line><line x1="12" y1="21" x2="12" y2="23"></line><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line><line x1="1" y1="12" x2="3" y2="12"></line><line x1="21" y1="12" x2="23" y2="12"></line><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line></svg>
                <svg class="theme-icon-moon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path></svg>
                <span data-report-theme-label data-label-dark="{{ $isEn ? 'Dark' : 'Gelap' }}" data-label-light="{{ $isEn ? 'Light' : 'Terang' }}">{{ $isEn ? 'Dark' : 'Gelap' }}</span>
            </button>
            <div class="lang-switch" aria-label="{{ $isEn ? 'Language switch' : 'Pilihan bahasa' }}">
                <a href="{{ route('scans.va-report', ['scan' => $scan, 'lang' => 'id']) }}" class="{{ ! $isEn ? 'active' : '' }}">ID</a>
                <a href="{{ route('scans.va-report', ['scan' => $scan, 'lang' => 'en']) }}" class="{{ $isEn ? 'active' : '' }}">EN</a>
            </div>
            <button type="button" class="btn-toolbar btn-toolbar-print" onclick="window.print()">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                <span>{{ $isEn ? 'Print / Save VA PDF' : 'Cetak / Simpan VA PDF' }}</span>
            </button>
        </div>
    </div>

    <div class="report-page-wrapper">
        {{-- Document Header --}}
        <header class="va-header">
            <div class="va-header-top">
                <div class="brand-mark">
                    <img src="{{ asset('pentesin-mark.svg') }}" width="24" height="24" alt="">
                    <span>pentesin<span class="brand-dot">.</span></span>
                </div>
                <span class="classification-pill">{{ $isEn ? 'CONFIDENTIAL · VULNERABILITY ASSESSMENT' : 'RAHASIA · EVALUASI KERENTANAN' }}</span>
            </div>

            <div class="va-doc-subtitle">{{ $isEn ? 'Security Assessment & Coverage Verification Record' : 'Catatan Verifikasi Cakupan & Evaluasi Kerentanan' }}</div>
            <h1 class="va-doc-title">{{ $isEn ? 'Vulnerability Assessment Report' : 'Laporan Vulnerability Assessment' }}</h1>
            <div class="va-doc-target">{{ $scopeTargets }}</div>

            <div class="meta-grid">
                <div class="meta-cell">
                    <div class="meta-label">{{ $isEn ? 'Document ID / Version' : 'ID Dokumen / Versi' }}</div>
                    <div class="meta-value">{{ $reportId }} · v1.0</div>
                </div>
                <div class="meta-cell">
                    <div class="meta-label">{{ $isEn ? 'Mode & Status' : 'Mode & Status' }}</div>
                    <div class="meta-value">{{ strtoupper($modeLabel) }} · {{ strtoupper($statusLabel) }}</div>
                </div>
                <div class="meta-cell">
                    <div class="meta-label">{{ $isEn ? 'Assessment Window' : 'Waktu & Durasi' }}</div>
                    <div class="meta-value">{{ $started?->format('d M Y H:i') ?? '—' }} ({{ $durationStr }})</div>
                </div>
                <div class="meta-cell">
                    <div class="meta-label">{{ $isEn ? 'Coverage Source' : 'Sumber Data Cakupan' }}</div>
                    <div class="meta-value">{{ $hasCoverageData ? ($isEn ? 'coverage.json Ledger' : 'Catatan coverage.json') : ($isEn ? 'Legacy Findings Fallback' : 'Fallback Temuan Lama') }}</div>
                </div>
            </div>
        </header>

        {{-- Section 1: Executive Summary --}}
        <section class="report-section">
            <div class="section-heading">
                <h2>{{ $isEn ? '1. Executive Summary & Risk Posture' : '1. Ringkasan Eksekutif & Postur Risiko' }}</h2>
                <span class="section-ref">{{ $isEn ? 'Section 1' : 'Bagian 1' }}</span>
            </div>

            <div class="posture-banner {{ $postureClass }}">
                <span class="posture-icon" aria-hidden="true">
                    @if($postureClass === 'posture-vuln')
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                    @elseif($postureClass === 'posture-partial')
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                    @else
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><path d="m9 12 2 2 4-4"></path></svg>
                    @endif
                </span>
                <div>
                    <h3>{{ $postureTitle }}</h3>
                    <p>{{ $postureDesc }}</p>
                </div>
            </div>

            <div class="kpi-grid">
                <div class="kpi-card is-total">
                    <div class="kpi-num">{{ $totalTested }}</div>
                    <div class="kpi-label">{{ $isEn ? 'Recorded Checks' : 'Total Pemeriksaan Tercatat' }}</div>
                    <div class="kpi-sub">{{ $applicableTotal }} {{ $isEn ? 'applicable' : 'relevan' }} · {{ $naCount }} N/A</div>
                </div>
                <div class="kpi-card is-safe">
                    <div class="kpi-num">{{ $safeTotal }}</div>
                    <div class="kpi-label">{{ $isEn ? 'No Issue Found' : 'Tidak Ditemukan Celah' }}</div>
                    <div class="kpi-sub">{{ $noIssueCount }} {{ $isEn ? 'clear' : 'bersih' }} · {{ $ruledOutCount }} {{ $isEn ? 'ruled out' : 'dieliminasi' }}</div>
                </div>
                <div class="kpi-card is-vuln">
                    <div class="kpi-num">{{ $reportedTotal }}</div>
                    <div class="kpi-label">{{ $isEn ? 'Vulnerable Checks' : 'Pemeriksaan Rentan' }}</div>
                    <div class="kpi-sub">{{ count($findings) }} {{ $isEn ? 'confirmed finding(s)' : 'temuan terkonfirmasi' }}</div>
                </div>
                <div class="kpi-card is-warn">
                    <div class="kpi-num">{{ $followUpTotal + $gapCount }}</div>
                    <div class="kpi-label">{{ $isEn ? 'Follow-Up & Gaps' : 'Tindak Lanjut & Gap' }}</div>
                    <div class="kpi-sub">{{ $followUpTotal }} {{ $isEn ? 'follow-up' : 'tindak lanjut' }} · {{ $gapCount }} {{ $isEn ? 'gap(s)' : 'kesenjangan' }}</div>
                </div>
            </div>

            <div class="sev-summary-grid" aria-label="{{ $isEn ? 'Severity breakdown' : 'Distribusi keparahan temuan' }}">
                @foreach(['critical', 'high', 'medium', 'low', 'info'] as $sevKey)
                    <div class="sev-box is-{{ $sevKey }}">
                        <span class="sev-box-label">{{ $sevLabels[$sevKey] }}</span>
                        <span class="sev-box-count">{{ $sevCounts[$sevKey] }}</span>
                    </div>
                @endforeach
            </div>

            @if($totalTested > 0)
                <div class="dist-card">
                    <div class="dist-header">
                        <span>{{ $isEn ? 'Verification Outcome Distribution' : 'Distribusi Hasil Pemeriksaan' }}</span>
                        <span>{{ $isEn ? 'Clear Rate (Applicable Checks)' : 'Rasio Tanpa Celah (Pemeriksaan Relevan)' }}: {{ $applicablePct($safeTotal) }}%</span>
                    </div>
                    <div class="dist-bar" aria-hidden="true">
                        @if($reportedTotal > 0)
                            <div class="dist-seg-vuln" style="width: {{ $pct($reportedTotal) }}%"></div>
                        @endif
                        @if($safeTotal > 0)
                            <div class="dist-seg-safe" style="width: {{ $pct($safeTotal) }}%"></div>
                        @endif
                        @if($followUpTotal > 0)
                            <div class="dist-seg-follow" style="width: {{ $pct($followUpTotal) }}%"></div>
                        @endif
                        @if($naCount > 0)
                            <div class="dist-seg-na" style="width: {{ $pct($naCount) }}%"></div>
                        @endif
                    </div>
                    <div class="dist-legend">
                        <span class="dist-legend-item"><i class="dot" style="background:#b42318"></i> {{ $isEn ? 'Vulnerable' : 'Rentan' }}: {{ $reportedTotal }} ({{ $pct($reportedTotal) }}%)</span>
                        <span class="dist-legend-item"><i class="dot" style="background:#2a6c5f"></i> {{ $isEn ? 'No Issue / Ruled Out' : 'Bersih / Dieliminasi' }}: {{ $safeTotal }} ({{ $pct($safeTotal) }}%)</span>
                        <span class="dist-legend-item"><i class="dot" style="background:#b45309"></i> {{ $isEn ? 'Follow-Up' : 'Tindak Lanjut' }}: {{ $followUpTotal }} ({{ $pct($followUpTotal) }}%)</span>
                        <span class="dist-legend-item"><i class="dot" style="background:#9ca3af"></i> {{ $isEn ? 'Not Applicable (N/A)' : 'Tidak Berlaku (N/A)' }}: {{ $naCount }} ({{ $pct($naCount) }}%)</span>
                    </div>
                </div>
            @endif

            @if(! $hasCoverageData)
                <div class="notice-box is-warn">
                    <strong>{{ $isEn ? 'Legacy Scan Notice:' : 'Catatan Data Scan Lama:' }}</strong>
                    {{ $isEn
                        ? 'This scan did not produce a coverage.json ledger. Only reported findings are listed below; negative verification checks were not logged separately.'
                        : 'Pemindaian ini belum menghasilkan berkas coverage.json. Hanya temuan kerentanan yang tersedia; hasil pemeriksaan yang tidak menemukan celah belum tercatat terpisah.' }}
                </div>
            @elseif(! empty($caveats) || ! $isComplete)
                <div class="notice-box is-warn">
                    <strong>{{ $isEn ? 'Partial Assessment Notice' : 'Catatan Kelengkapan Asesmen' }}</strong>
                    @if(! empty($completeness['exit_reason']))
                        <span>— {{ $exitReasonLabel((string) $completeness['exit_reason']) }}</span>
                    @endif
                    @if(! empty($caveats))
                        <ul>
                            @foreach($caveats as $caveat)
                                <li>{!! $renderInline($caveat) !!}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
        </section>

        {{-- Section 2: Methodology, Scope & Classification Criteria --}}
        <section class="report-section">
            <div class="section-heading">
                <h2>{{ $isEn ? '2. Scope, Methodology & Rating Criteria' : '2. Ruang Lingkup, Metodologi & Kriteria Penilaian' }}</h2>
                <span class="section-ref">{{ $isEn ? 'Section 2' : 'Bagian 2' }}</span>
            </div>
            <div class="criteria-grid">
                <div>
                    <h3 class="sub-title">{{ $isEn ? 'Assessment Approach' : 'Pendekatan Pengujian' }}</h3>
                    <ul class="method-list">
                        <li><strong>{{ $isEn ? 'Authorized Scope:' : 'Ruang Lingkup:' }}</strong> {{ $scopeTargets }}</li>
                        <li><strong>{{ $isEn ? 'Methodology:' : 'Metodologi:' }}</strong> {{ $isEn ? 'Point-in-time black-box Vulnerability Assessment aligned with PTES and OWASP WSTG surface verification principles.' : 'Evaluasi kerentanan black-box pada titik waktu tertentu, mengacu pada prinsip pemetaan dan verifikasi PTES serta OWASP WSTG.' }}</li>
                        <li><strong>{{ $isEn ? 'Verification Standard:' : 'Standar Verifikasi:' }}</strong> {{ $isEn ? 'Every check records an explicit outcome with supporting evidence. Checks marked Not Applicable (N/A) are excluded from the clear-rate calculation.' : 'Setiap pemeriksaan mencatat status eksplisit beserta bukti pendukung. Pemeriksaan Tidak Berlaku (N/A) dipisahkan dari perhitungan rasio tanpa celah.' }}</li>
                        <li><strong>{{ $isEn ? 'Severity Scale:' : 'Skala Keparahan:' }}</strong> {{ $isEn ? 'CVSS v3.1 — Critical (9.0–10.0), High (7.0–8.9), Medium (4.0–6.9), Low (0.1–3.9), Informational (0.0).' : 'CVSS v3.1 — Kritis (9.0–10.0), Tinggi (7.0–8.9), Sedang (4.0–6.9), Rendah (0.1–3.9), Informasional (0.0).' }}</li>
                    </ul>
                </div>
                <div>
                    <h3 class="sub-title">{{ $isEn ? 'Outcome Classification' : 'Klasifikasi Status Pengujian' }}</h3>
                    <table class="va-table criteria-table">
                        <thead>
                            <tr>
                                <th style="width:155px">{{ $isEn ? 'Status' : 'Status' }}</th>
                                <th>{{ $isEn ? 'Definition' : 'Definisi' }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><span class="outcome-badge badge-vuln">{{ $isEn ? 'VULNERABLE' : 'RENTAN' }}</span></td>
                                <td class="evidence-text">{{ $isEn ? 'Confirmed issue mapped to a reported finding.' : 'Celah terkonfirmasi dan dicatat sebagai temuan.' }}</td>
                            </tr>
                            <tr>
                                <td><span class="outcome-badge badge-safe">{{ $isEn ? 'SAFE · NO ISSUE' : 'AMAN · BERSIH' }}</span></td>
                                <td class="evidence-text">{{ $isEn ? 'No exploitable flaw observed under tested conditions.' : 'Tidak ditemukan celah pada kondisi pengujian.' }}</td>
                            </tr>
                            <tr>
                                <td><span class="outcome-badge badge-safe">{{ $isEn ? 'SAFE · RULED OUT' : 'AMAN · DIELIMINASI' }}</span></td>
                                <td class="evidence-text">{{ $isEn ? 'Initial hypothesis disproven or mitigated.' : 'Dugaan awal gugur atau sudah termitigasi.' }}</td>
                            </tr>
                            <tr>
                                <td><span class="outcome-badge badge-followup">{{ $isEn ? 'FOLLOW-UP' : 'TINDAK LANJUT' }}</span></td>
                                <td class="evidence-text">{{ $isEn ? 'Blocked, partial, or requires additional access.' : 'Terbatas, parsial, atau butuh akses tambahan.' }}</td>
                            </tr>
                            <tr>
                                <td><span class="outcome-badge badge-na">{{ $isEn ? 'N/A' : 'TIDAK BERLAKU' }}</span></td>
                                <td class="evidence-text">{{ $isEn ? 'Control or check is not relevant to this surface.' : 'Kontrol atau skenario tidak relevan pada area ini.' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        {{-- Section 3: Confirmed Findings & Remediation Priority --}}
        <section class="report-section">
            <div class="section-heading">
                <h2>{{ $isEn ? '3. Confirmed Findings & Remediation Priority' : '3. Daftar Temuan Terkonfirmasi & Prioritas Perbaikan' }}</h2>
                <span class="section-ref">{{ $isEn ? 'Section 3' : 'Bagian 3' }}</span>
            </div>

            @if(! empty($findings))
                <p class="section-lead">
                    {{ $isEn
                        ? 'Confirmed vulnerabilities ordered from highest to lowest severity. Refer to the companion Pentest Report PDF for full Proof-of-Concept payloads, HTTP transcripts, and complete remediation instructions.'
                        : 'Daftar kerentanan terkonfirmasi yang diurutkan dari keparahan tertinggi ke terendah. Untuk transkrip HTTP lengkap, kode Proof-of-Concept, serta panduan remediasi teknis mendetail, rujuk Laporan Pentest PDF.' }}
                </p>
                <table class="va-table">
                    <thead>
                        <tr>
                            <th style="width:94px">{{ $isEn ? 'Severity' : 'Keparahan' }}</th>
                            <th style="width:108px">ID / CWE</th>
                            <th>{{ $isEn ? 'Finding Title, Endpoint & Priority Action' : 'Judul Temuan, Endpoint & Langkah Prioritas' }}</th>
                            <th style="width:122px">{{ $isEn ? 'CVSS / Confidence' : 'CVSS / Keyakinan' }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($findings as $f)
                            @php
                                $sev = strtolower((string) ($f['severity'] ?? 'info'));
                                if (! in_array($sev, ['critical', 'high', 'medium', 'low', 'info'], true)) {
                                    $sev = 'info';
                                }
                                $endpoint = trim((string) ($f['endpoint'] ?? ($f['target'] ?? ($scan->target ?? '—'))));
                                $method = strtoupper(trim((string) ($f['method'] ?? '')));
                                $endpointDisplay = ($method !== '' && $endpoint !== '—' && ! str_starts_with(strtoupper($endpoint), $method . ' '))
                                    ? "{$method} {$endpoint}"
                                    : $endpoint;
                                $confRaw = strtolower(trim((string) ($f['confidence'] ?? ($f['validation_status'] ?? ''))));
                                $confText = $confidenceLabels[$confRaw] ?? ($confRaw !== '' ? ucfirst($confRaw) : ($isEn ? 'Not specified' : 'Tidak tercantum'));
                                $effortRaw = strtolower(trim((string) ($f['fix_effort'] ?? '')));
                                $effortText = $effortLabels[$effortRaw] ?? '';
                                $remedLine = $firstRemediation($f['remediation_steps'] ?? ($f['remediation'] ?? ''));
                            @endphp
                            <tr>
                                <td>
                                    <span class="sev-pill sev-{{ $sev }}">{{ strtoupper($sevLabels[$sev]) }}</span>
                                    @if($effortText !== '')
                                        <span class="source-tag">{{ $isEn ? 'Effort:' : 'Upaya:' }} {{ $effortText }}</span>
                                    @endif
                                </td>
                                <td class="agent-cell">
                                    {{ $f['id'] ?? '—' }}
                                    @if(! empty($f['cwe']))
                                        <span class="source-tag">{{ $f['cwe'] }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div style="font-weight:600;color:var(--c-ink)">{!! $renderInline((string) ($f['title'] ?? ($isEn ? 'Untitled Finding' : 'Temuan Tanpa Judul'))) !!}</div>
                                    <div class="surface-name" style="font-weight:500;color:var(--c-muted);margin-top:3px">{{ $endpointDisplay }}</div>
                                    @if($remedLine !== '')
                                        <div class="remed-note"><strong>{{ $isEn ? 'Priority fix:' : 'Prioritas perbaikan:' }}</strong> {!! $renderInline($remedLine) !!}</div>
                                    @endif
                                </td>
                                <td class="agent-cell">
                                    {{ $formatCvss($f) }}
                                    <span class="source-tag">{{ $confText }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="posture-banner posture-safe" style="margin-bottom:0">
                    <div>
                        <h3>{{ $isEn ? 'No Confirmed Vulnerabilities' : 'Tidak Ada Kerentanan Terkonfirmasi' }}</h3>
                        <p>{{ $isEn ? 'No exploitable security findings were filed during this assessment run.' : 'Tidak ada temuan kerentanan yang dapat dieksploitasi yang dilaporkan pada pemindaian ini.' }}</p>
                    </div>
                </div>
            @endif
        </section>

        {{-- Section 4: Surface-by-Surface VA Matrix --}}
        <section class="report-section">
            <div class="section-heading">
                <h2>{{ $isEn ? '4. Vulnerability Assessment Matrix' : '4. Matriks Cakupan & Hasil Pengujian' }}</h2>
                <span class="section-ref">{{ $isEn ? 'Section 4' : 'Bagian 4' }}</span>
            </div>

            @if(! empty($entries))
                <div class="matrix-controls no-print">
                    <div class="filter-pills" id="va-filter-pills">
                        <button type="button" class="filter-pill active" data-filter="all">{{ $isEn ? 'All' : 'Semua' }} ({{ count($entries) }})</button>
                        <button type="button" class="filter-pill" data-filter="vuln">{{ $isEn ? 'Vulnerable' : 'Rentan' }} ({{ $reportedTotal }})</button>
                        <button type="button" class="filter-pill" data-filter="safe">{{ $isEn ? 'No Issue' : 'Aman' }} ({{ $safeTotal }})</button>
                        <button type="button" class="filter-pill" data-filter="other">{{ $isEn ? 'Follow-Up / N/A' : 'Tindak Lanjut / N/A' }} ({{ $followUpTotal + $naCount }})</button>
                    </div>
                    <input type="search" id="va-matrix-search" class="matrix-search" placeholder="{{ $isEn ? 'Search endpoint or note...' : 'Cari endpoint atau catatan...' }}">
                </div>

                <table class="va-table" id="va-matrix-table">
                    <thead>
                        <tr>
                            <th style="width:34px">#</th>
                            <th style="width:27%">{{ $isEn ? 'Surface & Risk Class' : 'Area / Endpoint & Kelas Risiko' }}</th>
                            <th style="width:16%">{{ $isEn ? 'Result' : 'Status Hasil' }}</th>
                            <th>{{ $isEn ? 'Verification Evidence & Notes' : 'Bukti & Catatan Verifikasi' }}</th>
                            <th style="width:15%">{{ $isEn ? 'Verified By' : 'Diverifikasi Oleh' }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($entries as $idx => $entry)
                            @php
                                $outcome = (string) ($entry['outcome'] ?? 'unknown');
                                $meta = $outcomeMeta($outcome);
                                $prevOutcomes = is_array($entry['previous_outcomes'] ?? null)
                                    ? array_filter($entry['previous_outcomes'], 'is_string')
                                    : [];
                                $evidenceRaw = trim((string) ($entry['evidence'] ?? ''));
                            @endphp
                            <tr class="{{ $meta['row'] }}" data-group="{{ $meta['group'] }}" data-search="{{ strtolower((string) ($entry['surface'] ?? '') . ' ' . (string) ($entry['risk_area'] ?? '') . ' ' . $evidenceRaw) }}">
                                <td class="agent-cell" style="color:var(--c-subtle)">{{ $idx + 1 }}</td>
                                <td>
                                    <div class="surface-name">{{ $entry['surface'] ?? '—' }}</div>
                                    <div class="risk-area">{{ $entry['risk_area'] ?? ($isEn ? 'General security check' : 'Pemeriksaan keamanan umum') }}</div>
                                </td>
                                <td>
                                    <span class="outcome-badge {{ $meta['badge'] }}">{{ $meta['label'] }}</span>
                                    @if($meta['sub'] !== '')
                                        <div class="outcome-sub">{{ $meta['sub'] }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="evidence-text">{!! $evidenceRaw !== '' ? $renderInline($evidenceRaw) : e($isEn ? 'No additional note recorded.' : 'Tidak ada catatan tambahan.') !!}</div>
                                    @if(! empty($prevOutcomes))
                                        <div class="history-chip">{{ $isEn ? 'History:' : 'Riwayat:' }} {{ implode(' -> ', $prevOutcomes) }} -> {{ $outcome }}</div>
                                    @endif
                                </td>
                                <td class="agent-cell">
                                    {{ $entry['recorded_by'] ?? 'Pentesin' }}
                                    <span class="source-tag">{{ $sourceLabel((string) ($entry['source'] ?? 'coverage')) }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="notice-box">
                    {{ $isEn
                        ? 'No surface coverage entries were recorded for this assessment.'
                        : 'Belum ada entri cakupan pengujian yang tercatat pada pemindaian ini.' }}
                </div>
            @endif
        </section>

        {{-- Section 5: Agents & Coverage Gaps --}}
        <section class="report-section">
            <div class="section-heading">
                <h2>{{ $isEn ? '5. Execution Audit & Coverage Gaps' : '5. Audit Pelaksanaan Agen & Kesenjangan Cakupan' }}</h2>
                <span class="section-ref">{{ $isEn ? 'Section 5' : 'Bagian 5' }}</span>
            </div>

            @if(! empty($skillsExercised))
                <div style="margin-bottom:18px">
                    <div class="sub-title">{{ $isEn ? 'Security Modules Exercised' : 'Modul Pengujian yang Dijalankan' }}</div>
                    <div class="skill-list">
                        @foreach($skillsExercised as $skill)
                            <span class="skill-chip">{{ $skill }}</span>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="two-col-grid">
                <div>
                    <h3 class="sub-title">{{ $isEn ? 'Assessment Agents' : 'Agen Pelaksana' }}</h3>
                    @if(! empty($agents))
                        <table class="va-table">
                            <thead>
                                <tr>
                                    <th>{{ $isEn ? 'Agent' : 'Agen' }}</th>
                                    <th>{{ $isEn ? 'Status' : 'Status' }}</th>
                                    <th>{{ $isEn ? 'Modules' : 'Modul' }}</th>
                                    @if($scan->mode === 'deep')
                                        <th>{{ $isEn ? 'Records' : 'Catatan' }}</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($agents as $agent)
                                    @php
                                        $agentSkills = is_array($agent['skills'] ?? null) ? implode(', ', $agent['skills']) : '';
                                        $agentStatus = strtolower((string) ($agent['status'] ?? 'completed'));
                                        $agentStatusText = match ($agentStatus) {
                                            'completed', 'done' => $isEn ? 'DONE' : 'SELESAI',
                                            'running' => $isEn ? 'RUNNING' : 'BERJALAN',
                                            'stopped' => $isEn ? 'STOPPED' : 'DIHENTIKAN',
                                            'failed', 'crashed' => $isEn ? 'FAILED' : 'GAGAL',
                                            'waiting' => $isEn ? 'WAITING' : 'MENUNGGU',
                                            default => strtoupper($agentStatus),
                                        };
                                    @endphp
                                    <tr>
                                        <td>
                                            <div style="font-weight:600">{{ $agent['agent_name'] ?? ($agent['name'] ?? 'Agent') }}</div>
                                            <div class="source-tag">{{ ! empty($agent['is_root']) ? ($isEn ? 'Coordinator' : 'Koordinator') : ($isEn ? 'Specialist' : 'Spesialis') }}</div>
                                        </td>
                                        <td class="agent-cell">{{ $agentStatusText }}</td>
                                        <td class="evidence-text">{{ $agentSkills !== '' ? $agentSkills : '—' }}</td>
                                        @if($scan->mode === 'deep')
                                            <td class="evidence-text">
                                                @if(is_array($agent['coverage_counts'] ?? null))
                                                    {{ (int) ($agent['coverage_counts']['recorded'] ?? 0) }} {{ $isEn ? 'recorded' : 'tercatat' }}<br>
                                                    {{ (int) ($agent['coverage_counts']['needs_follow_up'] ?? 0) }} {{ $isEn ? 'follow-up' : 'tindak lanjut' }}
                                                @else
                                                    {{ $isEn ? 'Unavailable' : 'Tidak tersedia' }}
                                                @endif
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @else
                        <div class="notice-box">{{ $isEn ? 'No agent telemetry recorded.' : 'Tidak ada telemetri agen tercatat.' }}</div>
                    @endif
                </div>

                <div>
                    <h3 class="sub-title">{{ $isEn ? 'Coverage Gaps & Pending Verification' : 'Kesenjangan Cakupan & Verifikasi Tertunda' }}</h3>
                    @if(! empty($gaps))
                        <table class="va-table">
                            <thead>
                                <tr>
                                    <th style="width:105px">{{ $isEn ? 'Category' : 'Kategori' }}</th>
                                    <th>{{ $isEn ? 'Detail' : 'Keterangan' }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($gaps as $gap)
                                    <tr class="row-followup">
                                        <td class="agent-cell">{{ $gapKindLabel((string) ($gap['kind'] ?? 'gap')) }}</td>
                                        <td class="evidence-text">
                                            @if(! empty($gap['surface']))
                                                <strong>{{ $gap['surface'] }}</strong>
                                                @if(! empty($gap['risk_area']))
                                                    ({{ $gap['risk_area'] }})
                                                @endif
                                                —
                                            @endif
                                            {!! $renderInline((string) ($gap['detail'] ?? ($isEn ? 'Requires manual verification.' : 'Memerlukan verifikasi lanjutan.'))) !!}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @else
                        <div class="notice-box" style="border-left-color:var(--c-safe);background:var(--c-safe-bg);border-color:var(--c-safe-border);color:var(--c-ink)">
                            <strong>{{ $isEn ? 'No Coverage Gaps Recorded' : 'Tidak Ada Kesenjangan Cakupan Tercatat' }}</strong> —
                            {{ $isEn ? 'All recorded checks reached a terminal status.' : 'Seluruh pemeriksaan tercatat telah mencapai status akhir.' }}
                        </div>
                    @endif
                </div>
            </div>
        </section>

        @if(! empty($workPlanItems))
            {{-- Appendix A: Dynamic Work Plan Execution Ledger (Separate from Coverage Matrix) --}}
            <section class="report-section">
                <div class="section-heading">
                    <h2>{{ $isEn ? 'Dynamic Work Plan Execution (Separate from Coverage Ledger)' : 'Rencana Kerja Dinamis (Terpisah dari Coverage Ledger)' }}</h2>
                    <span class="section-ref">{{ $isEn ? 'Appendix A' : 'Lampiran A' }}</span>
                </div>
                <p class="section-lead">
                    {{ $isEn
                        ? 'Tracks execution tasks, assigned agents, status transitions, and evidence pointers. Final security verification outcomes remain solely in the Coverage Matrix (Section 4).'
                        : 'Mencatat daftar pekerjaan yang direncanakan atau dijalankan beserta agen penanggung jawab, alasan, dan rujukan bukti. Kesimpulan akhir pengujian keamanan tetap berada terpisah pada Matriks Cakupan (Bagian 4).' }}
                </p>
                @php
                    $wpStatusMeta = fn (string $st): array => match ($st) {
                        'done' => ['badge' => 'badge-safe', 'label' => $isEn ? 'DONE' : 'SELESAI'],
                        'in_progress' => ['badge' => 'badge-progress', 'label' => $isEn ? 'IN PROGRESS' : 'BERJALAN'],
                        'blocked' => ['badge' => 'badge-vuln', 'label' => $isEn ? 'BLOCKED' : 'TERHAMBAT'],
                        'not_applicable' => ['badge' => 'badge-na', 'label' => $isEn ? 'NOT APPLICABLE' : 'TIDAK BERLAKU'],
                        'needs_follow_up' => ['badge' => 'badge-followup', 'label' => $isEn ? 'NEEDS FOLLOW-UP' : 'PERLU TINDAK LANJUT'],
                        default => ['badge' => 'badge-pending', 'label' => $isEn ? 'PENDING' : 'BELUM DIKERJAKAN'],
                    };
                @endphp
                <table class="va-table">
                    <thead>
                        <tr>
                            <th style="width:76px">ID</th>
                            <th style="width:27%">{{ $isEn ? 'Task & Target Surface' : 'Item Kerja & Permukaan Target' }}</th>
                            <th style="width:15%">{{ $isEn ? 'Status' : 'Status' }}</th>
                            <th style="width:16%">{{ $isEn ? 'Owner' : 'Penanggung Jawab' }}</th>
                            <th>{{ $isEn ? 'Reason & Evidence Links' : 'Alasan & Rujukan Bukti' }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($workPlanItems as $wp)
                            @php
                                $wpSt = (string) ($wp['status'] ?? 'pending');
                                $wpMeta = $wpStatusMeta($wpSt);
                                $wpRefs = is_array($wp['evidence_refs'] ?? null) ? $wp['evidence_refs'] : [];
                                $wpCov = is_array($wp['coverage_entry_ids'] ?? null) ? $wp['coverage_entry_ids'] : [];
                                $wpFind = is_array($wp['finding_ids'] ?? null) ? $wp['finding_ids'] : [];
                                $wpReason = trim((string) ($wp['reason'] ?? '')) !== '' ? (string) $wp['reason'] : (string) ($wp['source_evidence'] ?? '—');
                            @endphp
                            <tr>
                                <td class="agent-cell">
                                    {{ $wp['item_id'] ?? '—' }}
                                    <span class="source-tag">{{ $wp['origin'] ?? 'scope' }}</span>
                                </td>
                                <td>
                                    <div style="font-weight:600;color:var(--c-ink)">{{ $wp['title'] ?? '—' }}</div>
                                    <div class="surface-name" style="margin-top:3px">{{ $wp['surface'] ?? '—' }}</div>
                                </td>
                                <td><span class="outcome-badge {{ $wpMeta['badge'] }}">{{ $wpMeta['label'] }}</span></td>
                                <td class="agent-cell">
                                    {{ $wp['owner_agent_name'] ?? ($wp['owner_agent_id'] ?? '—') }}
                                    @if(! empty($wp['discovered_by']))
                                        <span class="source-tag">{{ $isEn ? 'by' : 'oleh' }} {{ $wp['discovered_by'] }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="evidence-text">{!! $renderInline($wpReason) !!}</div>
                                    @if(! empty($wpRefs) || ! empty($wpCov) || ! empty($wpFind))
                                        <div class="history-chip">
                                            @if(! empty($wpRefs)){{ $isEn ? 'Refs:' : 'Bukti:' }} {{ implode(', ', $wpRefs) }}@endif
                                            @if(! empty($wpCov)) · {{ $isEn ? 'Coverage:' : 'Cakupan:' }} {{ implode(', ', $wpCov) }}@endif
                                            @if(! empty($wpFind)) · {{ $isEn ? 'Findings:' : 'Temuan:' }} {{ implode(', ', $wpFind) }}@endif
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endif

        {{-- Section 6: Limitations, Disclaimer & Document Control --}}
        <section class="report-section">
            <div class="section-heading">
                <h2>{{ $isEn ? '6. Assessment Limitations & Document Control' : '6. Batasan Asesmen & Kontrol Dokumen' }}</h2>
                <span class="section-ref">{{ $isEn ? 'Section 6' : 'Bagian 6' }}</span>
            </div>
            <div class="disclaimer-card">
                <p>
                    <strong>{{ $isEn ? 'Scope & Interpretation:' : 'Ruang Lingkup & Interpretasi:' }}</strong>
                    {{ $isEn
                        ? 'This report documents the specific surfaces, endpoints, and security checks actively performed during the recorded black-box assessment window. Statuses marked NO ISSUE FOUND or RULED OUT indicate no reportable vulnerability was observed under the tested payloads, network access, and credentials available at scan time. They do not guarantee the absence of flaws in untested paths, authenticated states not supplied, or subsequent application changes. This document complements, and does not replace, the detailed Penetration Test Report.'
                        : 'Laporan ini mendokumentasikan permukaan, endpoint, dan skenario keamanan yang secara aktif diuji pada periode asesmen black-box yang tercatat. Status AMAN · BERSIH atau AMAN · DIELIMINASI menunjukkan tidak ditemukannya kerentanan yang dapat dilaporkan berdasarkan payload, akses jaringan, dan kredensial uji saat pemindaian berlangsung. Hasil ini tidak menjamin ketiadaan celah pada jalur yang tidak diuji, peran akun yang tidak tersedia, maupun perubahan sistem setelah periode pengujian. Dokumen ini melengkapi — bukan menggantikan — Laporan Pentest PDF.' }}
                </p>
                <div class="doc-footer-grid">
                    <div>
                        <div class="doc-footer-label">{{ $isEn ? 'Document ID' : 'ID Dokumen' }}</div>
                        <div class="doc-footer-value">{{ $reportId }}</div>
                    </div>
                    <div>
                        <div class="doc-footer-label">{{ $isEn ? 'Version / Status' : 'Versi / Status' }}</div>
                        <div class="doc-footer-value">v1.0 · {{ $statusLabel }}</div>
                    </div>
                    <div>
                        <div class="doc-footer-label">{{ $isEn ? 'Issued At' : 'Tanggal Terbit' }}</div>
                        <div class="doc-footer-value">{{ ($finished ?? $started ?? now())->format('d M Y H:i') }}</div>
                    </div>
                    <div>
                        <div class="doc-footer-label">{{ $isEn ? 'Prepared By' : 'Disusun Oleh' }}</div>
                        <div class="doc-footer-value">Pentesin Assessment Engine</div>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <script>
        (function () {
            const btn = document.getElementById('report-theme-toggle');
            const label = btn && btn.querySelector('[data-report-theme-label]');
            const syncLabel = () => {
                if (label) {
                    label.textContent = document.documentElement.dataset.theme === 'light'
                        ? (label.dataset.labelDark || 'Dark')
                        : (label.dataset.labelLight || 'Light');
                }
            };
            syncLabel();
            if (btn) {
                btn.addEventListener('click', () => {
                    const next = document.documentElement.dataset.theme === 'light' ? 'dark' : 'light';
                    document.documentElement.dataset.theme = next;
                    try { localStorage.setItem('pentesin-theme', next); } catch (_) {}
                    syncLabel();
                });
            }
        })();
        (function () {
            const pills = document.querySelectorAll('#va-filter-pills .filter-pill');
            const searchInput = document.getElementById('va-matrix-search');
            const rows = document.querySelectorAll('#va-matrix-table tbody tr');
            if (!rows.length) return;

            let activeGroup = 'all';
            const applyFilter = () => {
                const q = (searchInput ? searchInput.value : '').trim().toLowerCase();
                rows.forEach((row) => {
                    const groupMatch = activeGroup === 'all' || row.dataset.group === activeGroup;
                    const textMatch = !q || (row.dataset.search || '').includes(q);
                    row.style.display = groupMatch && textMatch ? '' : 'none';
                });
            };

            pills.forEach((btn) => {
                btn.addEventListener('click', () => {
                    pills.forEach((p) => p.classList.remove('active'));
                    btn.classList.add('active');
                    activeGroup = btn.dataset.filter || 'all';
                    applyFilter();
                });
            });

            if (searchInput) {
                searchInput.addEventListener('input', applyFilter);
            }
        })();
    </script>
</body>
</html>
