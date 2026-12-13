import cytoscape from 'cytoscape';

const statuses = { queued: 'Antrean', preparing: 'Persiapan', running: 'Berjalan', waiting: 'Menunggu', completed: 'Selesai', stopped: 'Dihentikan', failed: 'Gagal', crashed: 'Gagal', interrupted: 'Terputus' };
const terminal = new Set(['completed', 'failed', 'stopped', 'interrupted']);
const severityLabels = { critical: 'KRITIS', high: 'TINGGI', medium: 'SEDANG', low: 'RENDAH', info: 'INFORMASIONAL' };
const text = (value) => typeof value === 'string' ? value : JSON.stringify(value ?? '', null, 2);
const make = (tag, className, value) => { const el = document.createElement(tag); if (className) el.className = className; if (value !== undefined) el.textContent = text(value); return el; };

function buildCyStyles() {
    const isLight = document.documentElement.dataset.theme === 'light';
    const colors = getComputedStyle(document.documentElement);
    const token = (name, fallback) => colors.getPropertyValue(name).trim() || fallback;

    const accent = token('--accent', isLight ? '#0d9488' : '#2dd4bf');
    const warning = token('--warning', isLight ? '#b45309' : '#d29922');
    const critical = token('--critical', isLight ? '#dc2626' : '#f85149');
    const good = token('--good', isLight ? '#15803d' : '#3fb950');

    const nodeGrad = isLight ? '#ffffff #f1f5f9' : '#161d27 #0e131a';
    const nodeBorder = isLight ? '#cbd5e1' : '#2a3340';
    const nodeInk = isLight ? '#0f172a' : '#f0f3f6';
    const edgeLine = isLight ? '#cbd5e1' : '#2b3544';
    const edgeArrow = isLight ? '#64748b' : '#4b596b';
    const selectedBorder = isLight ? '#0f172a' : '#ffffff';

    return [
        {
            selector: 'node',
            style: {
                shape: 'round-rectangle',
                width: 176,
                height: 44,
                'corner-radius': 9,
                'background-fill': 'linear-gradient',
                'background-gradient-direction': 'to-bottom',
                'background-gradient-stop-colors': nodeGrad,
                'border-color': nodeBorder,
                'border-width': 1.5,
                'shadow-blur': isLight ? 10 : 14,
                'shadow-color': isLight ? '#0f172a' : '#000000',
                'shadow-opacity': isLight ? 0.10 : 0.42,
                'shadow-offset-y': 3,
                label: 'data(label)',
                'text-wrap': 'wrap',
                'text-max-width': 158,
                'font-family': 'Plus Jakarta Sans, ui-sans-serif, system-ui, sans-serif',
                'font-size': 11.5,
                'font-weight': 600,
                color: nodeInk,
                'text-valign': 'center',
                'text-halign': 'center',
            },
        },
        {
            selector: 'node[?is_root]',
            style: {
                width: 192,
                height: 48,
                'corner-radius': 10,
                'border-width': 2,
                'font-size': 12,
                'font-weight': 700,
            },
        },
        {
            selector: 'edge',
            style: {
                width: 1.6,
                'curve-style': 'round-taxi',
                'taxi-direction': 'downward',
                'taxi-radius': 12,
                'taxi-turn': 28,
                'taxi-turn-min-distance': 12,
                'line-color': edgeLine,
                'target-arrow-shape': 'triangle',
                'target-arrow-color': edgeArrow,
                'arrow-scale': 0.78,
            },
        },
        {
            selector: 'edge[status = "running"]',
            style: {
                'line-color': accent,
                'target-arrow-color': accent,
                width: 2,
                'line-style': 'dashed',
                'line-dash-pattern': [6, 4],
            },
        },
        {
            selector: 'edge[status = "completed"]',
            style: {
                'line-color': isLight ? '#86efac' : '#22543d',
                'target-arrow-color': good,
                width: 1.6,
            },
        },
        {
            selector: 'edge[status = "failed"], edge[status = "crashed"]',
            style: {
                'line-color': isLight ? '#fca5a5' : '#5b2129',
                'target-arrow-color': critical,
                width: 1.6,
            },
        },
        {
            selector: 'edge[status = "waiting"], edge[status = "queued"]',
            style: {
                'line-color': isLight ? '#fcd34d' : '#4a3d1a',
                'target-arrow-color': warning,
                width: 1.3,
                'line-style': 'dashed',
                'line-dash-pattern': [4, 4],
            },
        },
        {
            selector: 'node[status = "running"]',
            style: {
                'border-color': accent,
                'border-width': 2,
                'shadow-color': accent,
                'shadow-opacity': isLight ? 0.18 : 0.25,
                'shadow-blur': 20,
                'background-gradient-stop-colors': isLight ? '#f0fdfa #ccfbf1' : '#112c30 #0b1c20',
            },
        },
        {
            selector: 'node[status = "waiting"], node[status = "queued"]',
            style: {
                'border-color': warning,
                'border-width': 1.5,
                'border-style': 'dashed',
                'border-dash-pattern': [5, 3],
                'shadow-color': warning,
                'shadow-opacity': 0.16,
                'shadow-blur': 14,
                'background-gradient-stop-colors': isLight ? '#fffbeb #fef3c7' : '#251e12 #14100a',
            },
        },
        {
            selector: 'node[status = "completed"]',
            style: {
                'border-color': good,
                'border-width': 1.6,
                'shadow-color': good,
                'shadow-opacity': isLight ? 0.14 : 0.20,
                'shadow-blur': 16,
                'background-gradient-stop-colors': isLight ? '#f0fdf4 #dcfce7' : '#11261a #0b1710',
            },
        },
        {
            selector: 'node[status = "failed"], node[status = "crashed"]',
            style: {
                'border-color': critical,
                'border-width': 2,
                'shadow-color': critical,
                'shadow-opacity': isLight ? 0.18 : 0.24,
                'shadow-blur': 18,
                'background-gradient-stop-colors': isLight ? '#fef2f2 #fee2e2' : '#2d151b #190b0f',
            },
        },
        { selector: 'node:active', style: { 'border-color': accent, 'border-width': 2 } },
        {
            selector: 'node:selected',
            style: {
                'border-color': selectedBorder,
                'border-width': 2.5,
                'shadow-color': selectedBorder,
                'shadow-opacity': isLight ? 0.22 : 0.4,
                'shadow-blur': 22,
            },
        },
        { selector: 'node.dense', style: { width: 112, height: 34, 'font-size': 9, 'text-max-width': 100, 'corner-radius': 7 } },
        { selector: 'node.tight', style: { width: 84, height: 28, 'font-size': 0, 'corner-radius': 6 } },
        { selector: 'node.unlabeled', style: { label: '' } },
    ];
}

export function startScanWorkspace(root) {
    const get = (id) => document.getElementById(id);
    const modal = get('agent-modal'), transcript = get('agent-transcript'), findingsModal = get('finding-modal');
    let agents = new Map(), events = new Map(), selected = null, rendered = new Set();
    let status = root.dataset.status, cursor = 0, failures = 0, stopped = false, pendingCommand = null;
    let opener = null, follow = true, topology = '', foundSnapshot = '', previousCount = 0;
    let currentFindings = [], severityFilter = 'all';

    const cy = cytoscape({
        container: get('agent-graph'),
        elements: [],
        minZoom: 0.1,
        maxZoom: 2.2,
        wheelSensitivity: 0.2,
        style: buildCyStyles(),
    });

    const onThemeChange = () => {
        cy.style().fromJson(buildCyStyles()).update();
    };
    window.addEventListener('pentesin:theme-change', onThemeChange);

    const canSteer = () => Boolean(selected && ['running', 'queued', 'completed', 'failed', 'interrupted'].includes(status));
    const updateComposer = () => {
        const enabled = canSteer();
        const agentStatus = agents.get(selected)?.status;
        get('agent-message').disabled = !enabled;
        if (!enabled) {
            get('message-status').textContent = 'Scan sudah berhenti; riwayat tetap dapat dibaca.';
        } else if (['completed', 'failed', 'interrupted'].includes(status) || ['completed', 'failed', 'crashed'].includes(agentStatus)) {
            get('message-status').textContent = 'Kirim instruksi untuk melanjutkan agent. Pastikan koneksi dan kuota model sudah tersedia.';
        } else {
            get('message-status').textContent = 'Instruksi dikirim ke agent, bukan shell server.';
        }
    };

    function renderCleanToolArgs(args, body) {
        if (!args || typeof args !== 'object') {
            return make('div', 'clean-cmd-box', body);
        }
        if (args.cmd || args.command || Array.isArray(args.commands)) {
            const cmdBox = make('div', 'clean-cmd-box');
            const prompt = make('span', 'cmd-prompt', '$');
            const cmdText = make('code', 'cmd-text', body);
            cmdBox.append(prompt, cmdText);
            return cmdBox;
        }
        if (args.thought) {
            const thoughtBox = make('div', 'clean-thought-box');
            thoughtBox.textContent = args.thought;
            return thoughtBox;
        }
        if (args.task) {
            const taskBox = make('div', 'clean-task-box');
            const head = make('div', 'task-meta-heading');
            head.append(make('span', 'task-name-badge', args.name ?? 'Subagent'), make('span', 'task-label', 'Instruksi Tugas:'));
            taskBox.append(head, make('div', 'task-text', args.task));
            if (Array.isArray(args.skills) && args.skills.length) {
                const tags = make('div', 'param-tags');
                for (const s of args.skills) tags.append(make('span', 'param-tag skill', s));
                taskBox.append(tags);
            }
            return taskBox;
        }
        if (args.result_summary !== undefined || args.executive_summary !== undefined) {
            const card = make('div', 'clean-finish-box');
            const head = make('div', 'clean-finish-head');
            const isSuccess = args.success !== false;
            const badgeText = isSuccess ? 'Penyelesaian Tugas (Completed)' : 'Tugas Dihentikan / Gagal';
            head.append(make('span', `finish-badge ${isSuccess ? 'is-success' : 'is-failed'}`, badgeText));
            if (args.report_to_parent !== undefined) {
                head.append(make('span', 'finish-meta-tag', args.report_to_parent ? 'Lapor ke induk: Ya' : 'Lapor ke induk: Tidak'));
            }
            card.append(head);

            const summaryText = args.result_summary ?? args.executive_summary;
            if (summaryText) {
                const sec = make('div', 'finish-section');
                sec.append(make('div', 'finish-sec-title', 'Ringkasan Hasil:'));
                sec.append(make('div', 'finish-summary-text', String(summaryText)));
                card.append(sec);
            }
            if (args.methodology) {
                const sec = make('div', 'finish-section');
                sec.append(make('div', 'finish-sec-title', 'Metodologi:'));
                sec.append(make('div', 'finish-sec-body', String(args.methodology)));
                card.append(sec);
            }
            if (args.technical_analysis) {
                const sec = make('div', 'finish-section');
                sec.append(make('div', 'finish-sec-title', 'Analisis Teknis:'));
                sec.append(make('div', 'finish-sec-body', String(args.technical_analysis)));
                card.append(sec);
            }
            const findings = Array.isArray(args.findings) ? args.findings.filter(Boolean) : [];
            if (findings.length > 0) {
                const sec = make('div', 'finish-section');
                sec.append(make('div', 'finish-sec-title is-danger', `Temuan Kerentanan (${findings.length}):`));
                const list = make('ul', 'finish-item-list is-danger');
                for (const f of findings) {
                    const li = make('li', 'finish-list-item');
                    li.textContent = typeof f === 'object' ? JSON.stringify(f) : String(f);
                    list.append(li);
                }
                sec.append(list);
                card.append(sec);
            }
            const openItems = Array.isArray(args.open_items) ? args.open_items.filter(Boolean) : [];
            if (openItems.length > 0) {
                const sec = make('div', 'finish-section');
                sec.append(make('div', 'finish-sec-title is-warning', `Item Terbuka / Perlu Tindak Lanjut (${openItems.length}):`));
                const list = make('ul', 'finish-item-list is-warning');
                for (const item of openItems) {
                    const li = make('li', 'finish-list-item');
                    li.textContent = typeof item === 'object' ? JSON.stringify(item) : String(item);
                    list.append(li);
                }
                sec.append(list);
                card.append(sec);
            }
            const recs = Array.isArray(args.final_recommendations)
                ? args.final_recommendations.filter(Boolean)
                : (typeof args.recommendations === 'string' && args.recommendations.trim() ? [args.recommendations] : []);
            if (recs.length > 0) {
                const sec = make('div', 'finish-section');
                sec.append(make('div', 'finish-sec-title is-info', 'Rekomendasi:'));
                const list = make('ul', 'finish-item-list is-info');
                for (const r of recs) {
                    const li = make('li', 'finish-list-item');
                    li.textContent = typeof r === 'object' ? JSON.stringify(r) : String(r);
                    list.append(li);
                }
                sec.append(list);
                card.append(sec);
            }
            return card;
        }
        const grid = make('div', 'clean-params-grid');
        for (const [key, val] of Object.entries(args)) {
            if (val === null || val === undefined) continue;
            const isWide = (typeof val === 'string' && val.length > 50) || (Array.isArray(val) && val.length > 1);
            const row = make('div', `param-row ${isWide ? 'is-wide' : ''}`);
            row.append(make('span', 'param-key', key.replace(/_/g, ' ')));
            let valEl;
            if (Array.isArray(val)) {
                valEl = make('div', 'param-tags');
                for (const item of val) {
                    valEl.append(make('span', 'param-tag', typeof item === 'object' ? JSON.stringify(item) : String(item)));
                }
            } else if (typeof val === 'boolean') {
                valEl = make('span', `param-tag bool-${val}`, val ? 'ya' : 'tidak');
            } else if (typeof val === 'object') {
                valEl = make('pre', 'param-raw-json', text(val));
            } else {
                valEl = make('span', 'param-val', String(val));
            }
            row.append(valEl);
            grid.append(row);
        }
        return grid.children.length ? grid : make('div', 'clean-empty-param', '(tanpa parameter)');
    }

    function renderCleanResult(res) {
        if (res === null || res === undefined) {
            return make('div', 'clean-result-empty', '(tidak ada data hasil)');
        }
        let parsed = res;
        if (typeof res === 'string') {
            const trimmed = res.trim();
            if ((trimmed.startsWith('{') && trimmed.endsWith('}')) || (trimmed.startsWith('[') && trimmed.endsWith(']'))) {
                try { parsed = JSON.parse(trimmed); } catch { /* Keep string */ }
            }
        }
        if (typeof parsed === 'object' && parsed !== null) {
            if (Array.isArray(parsed)) {
                if (!parsed.length) return make('div', 'clean-result-empty', 'Daftar kosong (0 hasil)');
                const listCard = make('div', 'clean-items-list');
                for (let i = 0; i < Math.min(parsed.length, 10); i++) {
                    const item = parsed[i];
                    const row = make('div', 'clean-item-entry');
                    if (typeof item === 'object' && item !== null) {
                        const title = item.title ?? item.plugin ?? item.addr ?? item.name ?? item.target?.url ?? `#${i + 1}`;
                        const sub = item.detail?.title ?? item.description ?? (typeof item.target === 'string' ? item.target : '');
                        row.append(make('strong', 'item-title', title));
                        if (sub) row.append(make('span', 'item-sub', sub));
                    } else {
                        row.textContent = String(item);
                    }
                    listCard.append(row);
                }
                if (parsed.length > 10) {
                    listCard.append(make('div', 'clean-more-note', `+ ${parsed.length - 10} entri lainnya`));
                }
                return listCard;
            }

            if (parsed.outcome_counts !== undefined || (parsed.total_count !== undefined && Array.isArray(parsed.entries))) {
                const covCard = make('div', 'clean-coverage-card');
                const head = make('div', 'clean-coverage-head');
                head.append(make('strong', 'coverage-title', 'Rekapitulasi Cakupan Pengujian (Coverage)'));
                covCard.append(head);

                const outcomeLabels = {
                    reported: 'Ditemukan Celah',
                    ruled_out: 'Dikesampingkan (Aman)',
                    no_issue_found: 'Tidak Ada Celah',
                    needs_follow_up: 'Perlu Follow-up',
                    untested: 'Belum Diuji'
                };

                const statsRow = make('div', 'clean-stats-row');
                if (parsed.total_count !== undefined) {
                    const pill = make('div', 'stat-pill total');
                    pill.append(make('span', 'stat-pill-label', 'Total Area'), make('strong', 'stat-pill-val', String(parsed.total_count)));
                    statsRow.append(pill);
                }
                if (parsed.outcome_counts && typeof parsed.outcome_counts === 'object') {
                    for (const [k, v] of Object.entries(parsed.outcome_counts)) {
                        const pill = make('div', `stat-pill outcome-${k}`);
                        const lbl = outcomeLabels[k] ?? k.replace(/_/g, ' ');
                        pill.append(make('span', 'stat-pill-label', lbl), make('strong', 'stat-pill-val', String(v)));
                        statsRow.append(pill);
                    }
                }
                covCard.append(statsRow);

                if (Array.isArray(parsed.entries)) {
                    if (parsed.entries.length === 0) {
                        const emptyNote = make('div', 'coverage-empty-state');
                        emptyNote.textContent = parsed.filtered_count === 0 && parsed.total_count > 0
                            ? `Tidak ada area pengujian yang berstatus ini (${parsed.total_count} area lainnya sudah berstatus aman atau dilaporkan).`
                            : 'Belum ada data cakupan pengujian.';
                        covCard.append(emptyNote);
                    } else {
                        const listWrap = make('div', 'coverage-entries-list');
                        for (let i = 0; i < Math.min(parsed.entries.length, 12); i++) {
                            const entry = parsed.entries[i];
                            const item = make('div', 'coverage-entry-item');
                            const top = make('div', 'coverage-entry-top');
                            top.append(make('code', 'coverage-surface', entry.surface ?? entry.target ?? 'Target'));
                            if (entry.outcome) {
                                const outPill = make('span', `outcome-tag outcome-${entry.outcome}`, outcomeLabels[entry.outcome] ?? entry.outcome);
                                top.append(outPill);
                            }
                            item.append(top);
                            if (entry.risk_area) {
                                item.append(make('div', 'coverage-risk', `Kategori: ${entry.risk_area}`));
                            }
                            if (entry.evidence) {
                                item.append(make('div', 'coverage-evidence', entry.evidence));
                            }
                            listWrap.append(item);
                        }
                        if (parsed.entries.length > 12) {
                            listWrap.append(make('div', 'clean-more-note', `+ ${parsed.entries.length - 12} area pengujian lainnya`));
                        }
                        covCard.append(listWrap);
                    }
                }
                return covCard;
            }

            const container = make('div', 'clean-result-container');
            if (parsed.error) {
                const errBox = make('div', 'clean-result-error');
                errBox.append(make('span', 'error-icon', '✕'), make('div', 'error-text', String(parsed.error)));
                container.append(errBox);
            }
            if (parsed.message && !parsed.error) {
                container.append(make('div', 'clean-result-msg', String(parsed.message)));
            }
            if (parsed.note && !parsed.message) {
                container.append(make('div', 'clean-result-note', String(parsed.note)));
            }
            const stats = [];
            if (parsed.total_count !== undefined) stats.push({ label: 'Total', val: parsed.total_count });
            if (parsed.filtered_count !== undefined && parsed.filtered_count > 0) stats.push({ label: 'Tersaring', val: parsed.filtered_count });
            if (parsed.outcome_counts && typeof parsed.outcome_counts === 'object') {
                for (const [k, v] of Object.entries(parsed.outcome_counts)) {
                    stats.push({ label: k.replace(/_/g, ' '), val: v });
                }
            }
            if (parsed.count !== undefined && parsed.total_count === undefined) stats.push({ label: 'Jumlah', val: parsed.count });
            if (stats.length) {
                const statsRow = make('div', 'clean-stats-row');
                for (const s of stats) {
                    const pill = make('div', 'stat-pill');
                    pill.append(make('span', 'stat-pill-label', s.label), make('strong', 'stat-pill-val', String(s.val)));
                    statsRow.append(pill);
                }
                container.append(statsRow);
            }
            const skip = new Set(['error', 'message', 'note', 'total_count', 'filtered_count', 'outcome_counts', 'count', 'success', 'entries', 'connections', 'findings']);
            const kvList = make('div', 'clean-kv-list');
            let hasKv = false;
            for (const [k, v] of Object.entries(parsed)) {
                if (skip.has(k) || v === null || v === undefined) continue;
                hasKv = true;
                const isWide = (typeof v === 'string' && v.length > 50) || (Array.isArray(v) && v.length > 1);
                const row = make('div', `clean-kv-row ${isWide ? 'is-wide' : ''}`);
                row.append(make('span', 'clean-kv-key', k.replace(/_/g, ' ')));
                let valEl;
                if (typeof v === 'boolean') {
                    valEl = make('span', `clean-tag bool-${v}`, v ? 'ya' : 'tidak');
                } else if (Array.isArray(v)) {
                    valEl = make('div', 'clean-tags');
                    for (const item of v) {
                        valEl.append(make('span', 'clean-tag', typeof item === 'object' ? JSON.stringify(item) : String(item)));
                    }
                } else if (typeof v === 'object') {
                    valEl = make('pre', 'clean-nested-pre', text(v));
                } else {
                    valEl = make('span', 'clean-kv-val', String(v));
                }
                row.append(valEl);
                kvList.append(row);
            }
            if (hasKv) container.append(kvList);

            const listKey = ['connections', 'findings', 'entries'].find(k => Array.isArray(parsed[k]));
            if (listKey) {
                const arr = parsed[listKey];
                if (arr.length > 0) {
                    const listCard = make('div', 'clean-items-list');
                    for (let i = 0; i < Math.min(arr.length, 8); i++) {
                        const item = arr[i];
                        const row = make('div', 'clean-item-entry');
                        if (typeof item === 'object' && item !== null) {
                            const title = item.title ?? item.name ?? item.target ?? item.id ?? `#${i + 1}`;
                            const sub = item.description ?? item.state ?? '';
                            row.append(make('strong', 'item-title', title));
                            if (sub) row.append(make('small', 'item-sub', sub));
                        } else {
                            row.textContent = String(item);
                        }
                        listCard.append(row);
                    }
                    if (arr.length > 8) {
                        listCard.append(make('div', 'clean-more-note', `+ ${arr.length - 8} lainnya`));
                    }
                    container.append(listCard);
                }
            }
            if (!container.children.length) {
                if (parsed.success !== undefined) {
                    container.append(make('span', `clean-tag bool-${parsed.success}`, parsed.success ? 'Operasi berhasil' : 'Operasi selesai'));
                } else {
                    container.append(make('pre', 'clean-output-pre', text(parsed)));
                }
            }
            return container;
        }

        const str = String(res);
        const chunkMatch = str.match(/^Chunk ID: [a-f0-9]+\s*\n(?:Wall time: ([0-9.]+ seconds)\s*\n)?(?:Process exited with code (\d+)\s*\n)?Output:\s*\n?([\s\S]*)$/);
        if (chunkMatch) {
            const [, time, code, out] = chunkMatch;
            const box = make('div', 'clean-output-block');
            const metaBar = make('div', 'output-meta-bar');
            const codeNum = code ?? '0';
            metaBar.append(make('span', `exit-badge ${codeNum === '0' ? 'success' : 'fail'}`, `Exit ${codeNum}`));
            if (time) metaBar.append(make('span', 'output-time', time));
            box.append(metaBar, make('pre', 'clean-output-pre', out.trim() || '(tidak ada output)'));
            return box;
        }

        return make('pre', 'clean-output-pre', str);
    }

    const appendTranscript = () => {
        if (!selected) return;
        let added = false;
        const items = [...events.values()].filter(e => String(e.agent_id) === selected).sort((a, b) => Number(a.id) - Number(b.id));
        if (items.length && transcript.querySelector('.transcript-empty')) transcript.replaceChildren();
        for (const event of items) {
            const eventId = String(event.source_id ?? event.id);
            const key = `${eventId}:${event.version ?? 0}`;
            if (rendered.has(key)) continue;
            rendered.add(key); added = true;
            const data = event.data ?? {};
            const previous = [...transcript.children].find(node => node.dataset.eventId === eventId);
            const isUser = event.type === 'user_message' || data.role === 'user';
            const isError = data.metadata?.source === 'agent_error' || data.status === 'failed';
            const item = make('article', `event ${isUser ? 'user' : ''} ${isError ? 'is-error' : ''}`);
            item.dataset.eventId = eventId;
            const meta = make('div', 'event-meta');
            const defaultName = isUser ? 'Operator' : (event.type === 'chat' ? 'Agent' : 'Aktivitas');
            const toolName = data.name ?? data.tool_name ?? defaultName;
            const statusLabel = data.status === 'running' ? 'berjalan' : data.status === 'completed' ? 'selesai' : data.status === 'failed' ? 'gagal' : '';

            const titleWrap = make('div', 'event-title-wrap');
            titleWrap.append(make('strong', 'event-name', toolName));
            if (statusLabel) {
                titleWrap.append(make('span', `event-status-tag status-${data.status}`, statusLabel));
            }
            meta.append(titleWrap, make('span', 'event-time', event.created_at ? new Date(event.created_at).toLocaleTimeString('id-ID') : `#${event.id}`));

            let body;
            if (event.type === 'tool') {
                let args = data.args;
                if (typeof args === 'string') { try { args = JSON.parse(args); } catch { /* Keep plain command text. */ } }
                body = args?.cmd ?? args?.command ?? (Array.isArray(args?.commands) ? args.commands.map(command => command.command ?? command).join('\n') : text(args ?? '(argumen tidak tersedia)'));
                item.append(meta, renderCleanToolArgs(args, body));
            } else {
                const rawContent = typeof data === 'string' ? data : (data.content ?? data.text ?? data.message);
                if (rawContent === null || rawContent === undefined || String(rawContent).trim() === '') {
                    continue;
                }
                body = typeof rawContent === 'object' ? text(rawContent) : String(rawContent);
                item.append(meta, make('div', 'clean-chat-message', body));
            }
            if (event.type === 'tool' && data.result !== undefined && data.result !== null) {
                const output = make('details', 'command-output');
                output.open = text(data.result).length < 1200 || data.status === 'failed';
                output.append(make('summary', '', 'Hasil command'), renderCleanResult(data.result));
                item.append(output);
            }
            if (previous) previous.replaceWith(item); else transcript.append(item);
        }
        if (!items.length && !transcript.children.length) transcript.append(make('p', 'muted transcript-empty', 'Belum ada aktivitas tercatat untuk agent ini.'));
        if (added && follow) transcript.scrollTop = transcript.scrollHeight;
    };

    function openAgent(id, source = null) {
        selected = String(id); opener = source ?? document.activeElement;
        const agent = agents.get(selected); if (!agent) return;
        cy.nodes().unselect(); cy.getElementById(selected).select();
        if (cy.zoom() < 0.42) { cy.animate({ center: { eles: cy.getElementById(selected) }, zoom: 0.75, duration: 220 }); }
        get('agent-modal-title').textContent = agent.name ?? selected;
        const modalStatus = get('agent-modal-status');
        modalStatus.textContent = statuses[agent.status] ?? agent.status;
        modalStatus.dataset.status = agent.status ?? '';
        rendered = new Set(); transcript.replaceChildren(); follow = true;
        get('agent-message').value = ''; pendingCommand = null;
        get('message-status').textContent = 'Instruksi dikirim ke agent, bukan shell server.';
        appendTranscript(); updateComposer(); if (!modal.open) modal.showModal();
    }

    cy.on('tap', 'node', event => openAgent(event.target.id()));

    for (const dialog of [modal, findingsModal]) {
        dialog.querySelector('[data-close-dialog]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', event => { if (event.target === dialog) { const r = dialog.getBoundingClientRect(); if (event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom) dialog.close(); } });
        dialog.addEventListener('close', () => { if (dialog === modal) selected = null; opener?.focus?.(); });
    }

    transcript.addEventListener('scroll', () => { follow = transcript.scrollHeight - transcript.scrollTop - transcript.clientHeight < 80; });
    get('scroll-latest').addEventListener('click', () => { follow = true; transcript.scrollTop = transcript.scrollHeight; });
    get('graph-fit').addEventListener('click', () => fitReadable());
    get('graph-zoom-in').addEventListener('click', () => cy.zoom(Math.min(2, cy.zoom() * 1.2)));
    get('graph-zoom-out').addEventListener('click', () => cy.zoom(Math.max(0.2, cy.zoom() / 1.2)));

    const graphCard = get('graph-card');
    const graphExpandBtn = get('graph-expand');
    if (graphCard && graphExpandBtn) {
        graphExpandBtn.addEventListener('click', () => {
            const expanded = graphCard.classList.toggle('is-expanded');
            graphExpandBtn.setAttribute('aria-pressed', String(expanded));
            graphExpandBtn.title = expanded ? 'Keluar layar penuh' : 'Layar penuh';
            cy.resize();
            fitReadable();
        });
    }

    let fitPending = false;
    const fitReadable = () => {
        if (cy.nodes().empty()) return;
        cy.fit(undefined, 52);
        if (cy.zoom() > 1.0) cy.zoom(1.0);
        cy.center();
    };
    const refit = () => fitReadable();
    const syncDensity = () => {
        cy.nodes().toggleClass('unlabeled', cy.zoom() < 0.34);
    };
    const applyDensity = (count) => {
        const dense = count > 12 && count <= 30, tight = count > 30;
        cy.nodes().toggleClass('dense', dense).toggleClass('tight', tight);
        syncDensity();
    };
    cy.on('zoom', syncDensity);
    const resize = new ResizeObserver(() => { cy.resize(); if (fitPending) { fitPending = false; refit(); } });
    resize.observe(get('agent-graph'));

    const updateAgents = (list) => {
        agents = new Map(list.map(a => [String(a.id), a]));
        const signature = list.map(a => `${a.id}:${a.parent_id ?? ''}`).sort().join('|'), first = cy.nodes().empty();
        cy.batch(() => {
            for (const node of cy.nodes()) if (!agents.has(node.id())) cy.remove(node);
            for (const a of list) {
                const name = a.name ?? a.id;
                const data = {
                    id: String(a.id),
                    label: name,
                    status: a.status,
                    is_root: !a.parent_id
                };
                const node = cy.getElementById(data.id);
                if (node.empty()) cy.add({ group: 'nodes', data }); else node.data(data);
            }
            cy.edges().remove();
            for (const a of list) {
                if (a.parent_id && agents.has(String(a.parent_id)) && String(a.parent_id) !== String(a.id)) {
                    cy.add({
                        group: 'edges',
                        data: { id: `edge:${a.id}`, source: String(a.parent_id), target: String(a.id), status: a.status }
                    });
                }
            }
        });
        if (topology !== signature) {
            const keepView = !first && list.length === previousCount;
            const zoom = cy.zoom(), pan = cy.pan();
            applyDensity(list.length);
            cy.layout({ name: 'breadthfirst', directed: true, padding: 50, spacingFactor: list.length > 12 ? 1.05 : 1.15, fit: false, animate: false, avoidOverlap: true }).run();
            if (keepView) { cy.zoom(zoom); cy.pan(pan); }
            else { fitReadable(); fitPending = true; }
            topology = signature;
        }
        previousCount = list.length;
        get('graph-empty').hidden = list.length > 0; get('agent-count').textContent = String(list.length);
        if (!list.length) {
            const empty = get('graph-empty'), heading = empty.querySelector('h3'), note = empty.querySelector('p');
            if (terminal.has(status)) {
                heading.textContent = 'Tidak ada agent tercatat';
                note.textContent = 'Runner berhenti sebelum sempat menjalankan agent.';
            } else {
                heading.textContent = 'Menunggu agent pertama';
                note.textContent = 'Peta muncul setelah runner memulai pengujian.';
            }
        }
        const accessible = get('agent-list');
        const focusedId = accessible.contains(document.activeElement) ? document.activeElement.dataset.agentId : null;
        accessible.replaceChildren();
        for (const a of list) {
            const btn = make('button', 'agent-row'); btn.type = 'button'; btn.dataset.agentId = String(a.id);
            const dot = make('span', 'agent-dot'); dot.dataset.status = a.status ?? '';
            const label = make('span', 'agent-row-name', a.name ?? a.id);
            const state = make('span', 'agent-row-state', statuses[a.status] ?? a.status ?? '—'); state.dataset.status = a.status ?? '';
            btn.append(dot, label, state);
            btn.addEventListener('click', () => openAgent(a.id, btn));
            accessible.append(btn);
            if (focusedId === String(a.id)) btn.focus();
        }
        if (!list.length) accessible.append(make('p', 'side-empty', 'Belum ada agent.'));
        get('agent-list-count').textContent = String(list.length);
        if (selected) {
            const currentAgent = agents.get(selected);
            const modalStatus = get('agent-modal-status');
            modalStatus.textContent = statuses[currentAgent?.status] ?? 'Tidak aktif';
            modalStatus.dataset.status = currentAgent?.status ?? '';
            updateComposer();
        }
    };

    const showFinding = (f, source) => {
        opener = source;
        get('finding-modal-title').textContent = f.title ?? 'Kerentanan';
        const detail = get('finding-detail');
        detail.replaceChildren();

        const topRow = make('div', 'finding-detail-top');
        const sev = make('span', 'severity', severityLabels[f.severity] ?? f.severity ?? '—');
        sev.dataset.severity = f.severity;
        topRow.append(sev);

        if (f.poc_script_code) {
            const copyBtn = make('button', 'btn-row', 'Salin PoC');
            copyBtn.type = 'button';
            copyBtn.addEventListener('click', () => {
                if (navigator?.clipboard?.writeText) {
                    navigator.clipboard.writeText(String(f.poc_script_code)).then(() => {
                        copyBtn.textContent = 'PoC disalin';
                        setTimeout(() => { copyBtn.textContent = 'Salin PoC'; }, 1800);
                    }).catch(() => {});
                }
            });
            topRow.append(copyBtn);
        }
        detail.append(topRow);

        for (const [key, label] of [['target', 'Sasaran'], ['cvss', 'Skor CVSS'], ['cve', 'CVE'], ['cwe', 'CWE'], ['description', 'Deskripsi'], ['impact', 'Dampak'], ['technical_analysis', 'Analisis Teknis'], ['evidence', 'Bukti'], ['poc_description', 'Langkah reproduksi'], ['poc_script_code', 'Kode PoC'], ['remediation_steps', 'Rekomendasi perbaikan'], ['assumptions', 'Asumsi']]) {
            if (f[key] === undefined || f[key] === null || f[key] === '') continue;
            detail.append(make('h3', '', label), make(key === 'poc_script_code' ? 'pre' : 'div', 'report-text', text(f[key])));
        }
        findingsModal.showModal();
    };

    const updateArtifacts = (list) => {
        const container = get('scan-artifacts');
        container.replaceChildren();
        const reportTriggers = new Set(['penetration_test_report.md', 'vulnerabilities.json', 'coverage.json']);
        const isActiveScan = ['queued', 'running'].includes(status);
        const hasReportArtifact = Array.isArray(list) && list.some((name) => reportTriggers.has(name));
        const hasTerminalStatus = ['completed', 'stopped', 'interrupted', 'failed'].includes(status);
        const hasFindings = Boolean(get('findings').querySelector('.finding-card'));

        if (isActiveScan || (!hasReportArtifact && !hasTerminalStatus && !hasFindings)) {
            return;
        }

        const pdfLink = make('a', 'report-btn is-pdf', 'Laporan PDF');
        pdfLink.href = `${location.pathname}/report`;
        pdfLink.target = '_blank';
        pdfLink.rel = 'noopener';
        pdfLink.title = 'Lihat dan cetak Laporan Pentest PDF (Standar HackerOne / PTES)';
        pdfLink.insertAdjacentHTML('afterbegin', '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>');
        container.append(pdfLink);

        const vaLink = make('a', 'report-btn is-va', 'Vuln Report PDF');
        vaLink.href = `${location.pathname}/va-report`;
        vaLink.target = '_blank';
        vaLink.rel = 'noopener';
        vaLink.title = 'Lihat dan cetak Laporan Vulnerability Assessment PDF (Matriks Pengujian & Status Aman/Rentan)';
        vaLink.insertAdjacentHTML('afterbegin', '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><path d="m9 12 2 2 4-4"></path></svg>');
        container.append(vaLink);
    };

    const renderFindingsList = () => {
        const container = get('findings');
        container.replaceChildren();
        const filtered = severityFilter === 'all'
            ? currentFindings
            : currentFindings.filter((f) => String(f.severity ?? '').toLowerCase() === severityFilter);

        if (!currentFindings.length) {
            const empty = make('div', 'empty-state panel');
            empty.append(make('h3', '', 'Belum ada temuan.'), make('p', '', 'Ini bukan pernyataan bahwa target aman.'));
            container.append(empty);
            return;
        }
        if (!filtered.length) {
            const empty = make('div', 'empty-state panel');
            empty.append(make('h3', '', 'Tidak ada temuan pada tingkat keparahan ini.'), make('p', '', 'Pilih filter Semua untuk melihat seluruh temuan.'));
            container.append(empty);
            return;
        }
        for (const f of filtered) {
            const btn = make('button', 'finding-card'); btn.type = 'button';
            const sev = make('span', 'severity', severityLabels[f.severity] ?? f.severity ?? '—'); sev.dataset.severity = f.severity;
            const info = make('span'); info.append(make('strong', '', f.title ?? 'Kerentanan'), make('small', '', f.target ?? f.endpoint ?? f.id));
            btn.append(sev, info); btn.addEventListener('click', () => showFinding(f, btn)); container.append(btn);
        }
    };

    const sevFilterBtns = [...document.querySelectorAll('#finding-severity-filters [data-severity-filter]')];
    for (const btn of sevFilterBtns) {
        btn.addEventListener('click', () => {
            severityFilter = btn.dataset.severityFilter || 'all';
            for (const b of sevFilterBtns) b.classList.toggle('is-active', b === btn);
            renderFindingsList();
        });
    }

    const updateFindings = (list) => {
        currentFindings = list;
        get('finding-count').textContent = String(list.length);
        const signature = JSON.stringify(list);
        if (signature === foundSnapshot) return;
        foundSnapshot = signature;
        renderFindingsList();
    };

    const sendMessage = async () => {
        if (!canSteer()) return;
        const input = get('agent-message');
        const message = input.value.trim(); if (!message) return;
        if (input.disabled) return;
        const targetAgent = selected;
        input.disabled = true; get('message-status').textContent = 'Mengantrekan instruksi…';
        try {
            const response = await fetch(root.dataset.messages, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify({ agent_id: targetAgent, message }) });
            if (!response.ok) throw new Error(response.status === 419 ? 'Sesi berakhir. Muat ulang halaman.' : 'Instruksi ditolak. Periksa status agent atau koneksi.');
            const result = await response.json(); pendingCommand = result.command?.id ?? result.id;
            if (stopped) { status = 'queued'; stopped = false; poll(); }
            else if (['completed', 'failed', 'interrupted'].includes(status)) status = 'queued';
            input.value = ''; get('message-status').textContent = 'Instruksi tersimpan di antrean; menunggu worker mengambilnya.';
        } catch (error) { get('message-status').textContent = error.message; }
        finally { input.disabled = !canSteer(); if (canSteer()) input.focus(); }
    };

    get('agent-message-form').addEventListener('submit', event => { event.preventDefault(); sendMessage(); });
    get('agent-message').addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault(); sendMessage();
        }
    });

    const tokenBadge = get('scan-tokens-badge');
    if (tokenBadge) {
        tokenBadge.addEventListener('click', () => {
            const val = get('scan-tokens-val')?.textContent || '0';
            const inVal = get('scan-tokens-in')?.textContent || '0';
            const outVal = get('scan-tokens-out')?.textContent || '0';
            const textToCopy = `Total Token: ${val} (In: ${inVal} · Out: ${outVal})`;
            if (navigator?.clipboard?.writeText) {
                navigator.clipboard.writeText(textToCopy).then(() => {
                    const toast = make('div', 'token-copy-hint', '✓ Rincian token disalin');
                    document.body.append(toast);
                    setTimeout(() => toast.remove(), 2000);
                }).catch(() => {});
            }
        });
    }

    async function poll() {
        if (stopped) return;
        if (document.hidden) { setTimeout(poll, 5000); return; }
        let delay = 1000;
        try {
            const response = await fetch(`${root.dataset.feed}?after=${cursor}`, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!response.ok) throw new Error(response.status === 401 || response.status === 419 ? 'Sesi berakhir. Muat ulang halaman untuk masuk.' : 'Koneksi terputus; mencoba kembali.');
            const data = await response.json(); failures = 0;
            status = data.scan.status; get('scan-status-label').textContent = statuses[status] ?? status; get('scan-status').dataset.status = status;
            get('scan-phase').textContent = data.scan.phase ?? '—';
            get('scan-error').hidden = !data.scan.error; get('scan-error').textContent = data.scan.error ?? '';
            updateAgents(data.agents ?? []);
            updateArtifacts(data.scan.artifacts ?? []);
            if (data.scan.total_tokens !== undefined || data.scan.llm_usage) {
                const totalTokens = Number(data.scan.total_tokens ?? (data.scan.llm_usage?.total_tokens ?? 0));
                const inTokens = Number(data.scan.llm_usage?.input_tokens ?? 0);
                const outTokens = Number(data.scan.llm_usage?.output_tokens ?? 0);
                const badge = get('scan-tokens-badge');
                const valEl = get('scan-tokens-val');
                const inEl = get('scan-tokens-in');
                const outEl = get('scan-tokens-out');
                const sideEl = get('side-token-count');
                const formatted = totalTokens.toLocaleString('id-ID');
                if (valEl) valEl.textContent = formatted;
                if (inEl) inEl.textContent = inTokens.toLocaleString('id-ID');
                if (outEl) outEl.textContent = outTokens.toLocaleString('id-ID');
                if (sideEl) sideEl.textContent = formatted;
                if (badge) {
                    if (totalTokens > 0 || status === 'running') {
                        badge.style.display = 'inline-flex';
                    }
                    badge.classList.toggle('is-running', status === 'running');
                    badge.title = `Total token: ${formatted} (Input: ${inTokens.toLocaleString('id-ID')} · Output: ${outTokens.toLocaleString('id-ID')}) — Klik untuk menyalin`;
                }
            }
            for (const e of data.events ?? []) {
                const key = String(e.source_id ?? e.id), current = events.get(key);
                if (!current || Number(e.version ?? 0) >= Number(current.version ?? 0)) events.set(key, e);
            }
            cursor = Math.max(cursor, Number(data.cursor ?? 0), ...(data.events ?? []).map(e => Number(e.id)));
            appendTranscript(); updateFindings(data.findings ?? []);
            if (pendingCommand) { const cmd = (data.commands ?? []).find(c => String(c.id) === String(pendingCommand)); if (cmd) get('message-status').textContent = cmd.status === 'delivered' ? 'Instruksi diterima mailbox agent. Menunggu agent memprosesnya.' : cmd.status === 'failed' ? 'Instruksi gagal dikirim.' : 'Instruksi dalam antrean; menunggu runner.'; }
            if (data.scan.test_result) {
                const result = get('model-test-result'), test = data.scan.test_result;
                result.hidden = false;
                result.querySelector('[data-test="connection"]').textContent = test.connection ? 'Berhasil' : 'Gagal';
                result.querySelector('[data-test="latency_ms"]').textContent = `${Number(test.latency_ms) || 0} ms`;
                result.querySelector('[data-test="error"]').textContent = test.error ?? '';
            }
            get('connection-status').dataset.state = 'ok'; get('connection-status').textContent = terminal.has(status) ? 'Riwayat tersimpan · mode baca saja' : `Terhubung · diperbarui ${new Date().toLocaleTimeString('id-ID')}`;
            const stop = root.querySelector('form[data-confirm]'); if (stop && terminal.has(status)) stop.hidden = true;
            if (terminal.has(status) && (data.events ?? []).length < 200) stopped = true;
        } catch (error) { failures++; delay = Math.min(30000, 1000 * 2 ** Math.min(failures, 5)); get('connection-status').dataset.state = 'error'; get('connection-status').textContent = error.message; }
        if (!stopped) setTimeout(poll, delay);
    }

    poll();
    window.addEventListener('pagehide', () => {
        stopped = true;
        window.removeEventListener('pentesin:theme-change', onThemeChange);
        cy.destroy();
        resize.disconnect();
    }, { once: true });
}
