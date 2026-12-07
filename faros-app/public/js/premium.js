/* Presentation-only interactions for Dashboard and Bank. No financial API or SAP client. */
(() => {
    'use strict';
    let preview;
    let navigating = false;
    let activeBankSelection = false;
    let pendingBankSelection = null;
    let retryUrl = null;
    let bankState = null;
    let detailTab = 'allocation';
    let lastSavedScenario = '';
    const history = [];
    const $ = (selector) => document.querySelector(selector);
    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const num = (value) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(value);
    const money = (value) => value === null || value === undefined ? 'Belum tersedia' : `${value < 0 ? '−' : ''}Rp ${num(Math.abs(value))}`;
    const statusBadge = (status) => `<span class="premium-badge ${{ Matched: 'green', Review: 'warning', Unmatched: 'danger', Transfer: 'neutral', Open: 'neutral', Partial: 'warning', Draft: 'neutral', Approved: 'green' }[status] || 'neutral'}">${esc(status)}</span>`;

    function toast(text, error = false) {
        const target = $('[data-preview-toast]');
        target.replaceChildren();
        const message = document.createElement('span');
        message.textContent = text;
        const close = document.createElement('button');
        close.type = 'button';
        close.dataset.dismissToast = '';
        close.setAttribute('aria-label', 'Tutup notifikasi');
        close.textContent = '×';
        target.append(message, close);
        target.classList.toggle('error', error);
        target.hidden = false;
        // No timer-based processing claims. Message remains until the next interaction.
    }

    function requestState(text, error = false) {
        const target = $('[data-request-status]');
        target.replaceChildren();
        if (!error) {
            const spinner = document.createElement('span');
            spinner.className = 'premium-spinner';
            spinner.setAttribute('aria-hidden', 'true');
            target.append(spinner);
        }
        target.append(document.createTextNode(text));
        target.classList.toggle('error', error);
        target.hidden = false;
        if (error) {
            const retry = document.createElement('button');
            retry.type = 'button';
            retry.dataset.retryPreview = '';
            retry.textContent = 'Coba lagi';
            target.append(retry);
        }
    }

    async function navigate(url, push = true, refreshed = false, postForm = null) {
        const destination = new URL(url, location.href);
        if (destination.origin !== location.origin) return;
        const bankSelection = !postForm && destination.pathname === '/workspace/bank' && destination.searchParams.get('tab') === 'Matching' && destination.searchParams.has('bank_transaction_id');
        if (navigating) {
            if (activeBankSelection && bankSelection) pendingBankSelection = {url: destination.href, push, refreshed};
            if (postForm) toast('Tunggu sampai halaman selesai dimuat.');
            return;
        }
        navigating = true;
        activeBankSelection = bankSelection;
        retryUrl = postForm ? null : destination.href;
        const shell = $('#premium-shell');
        shell.classList.add('premium-shell-loading');
        shell.classList.toggle('premium-bank-selecting', bankSelection);
        shell.setAttribute('aria-busy', 'true');
        document.querySelectorAll('[data-refresh-preview]').forEach((button) => { button.disabled = true; });
        if(postForm){postForm.querySelector('button').disabled=true;postForm.querySelector('button').textContent='Menerapkan…';$('#main-content').inert=true;}
        requestState($('[data-operations-v3]') ? 'Memuat data FAROS…' : 'Memuat tampilan contoh…');
        try {
            const response = await fetch(destination, { method:postForm?'POST':'GET', body:postForm?new FormData(postForm):undefined, headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' });
            if((response.status===423&&response.headers.get('X-Faros-Session-Busy')==='1')||(response.status===503&&response.headers.get('X-Faros-Resource-Busy')==='1')){
                requestState(postForm?'Permintaan masih menunggu. Pilihan belum dikirim ulang; tunggu lalu terapkan kembali.':'Permintaan masih menunggu. Tunggu beberapa saat lalu klik Coba lagi.',!postForm);
                $('[data-request-status]')?.setAttribute('role','alert');
                return;
            }
            // Finish the serialized server request, but never replace the page with a superseded selection.
            if (pendingBankSelection?.url === destination.href) pendingBankSelection = null;
            if (pendingBankSelection) return;
            if (!response.ok && ![403,404,419,429,500,503].includes(response.status)) throw new Error('HTTP ' + response.status);
            const markup = await response.text();
            if (pendingBankSelection) return;
            const page = new DOMParser().parseFromString(markup, 'text/html');
            const next = page.querySelector('#premium-shell');
            if (!next) { location.assign(response.url); return; }
            shell.replaceWith(next);
            document.title = page.title;
            if (push) window.history.pushState({}, '', response.url);
            initialize();
            $('#main-content').focus({ preventScroll: true });
            if (refreshed) toast($('[data-operations-v3]') ? 'Data FAROS berhasil dimuat ulang.' : $('[data-control-v3]') ? 'Data hak akses berhasil dimuat ulang. Tidak ada sinkronisasi SAP.' : 'Fixture lokal berhasil dimuat ulang. Tidak ada sinkronisasi SAP.');
        } catch (error) {
            if (pendingBankSelection) return;
            if(postForm){location.assign('/context');return;}
            requestState('Tampilan gagal dimuat. Data sebelumnya tetap ditampilkan; silakan coba lagi.', true);
            $('[data-request-status]').setAttribute('role', 'alert');
        } finally {
            if(postForm && postForm.isConnected){postForm.querySelector('button').disabled=false;postForm.querySelector('button').textContent='Terapkan Global';$('#main-content').inert=false;}
            $('#premium-shell')?.classList.remove('premium-shell-loading', 'premium-bank-selecting');
            $('#premium-shell')?.removeAttribute('aria-busy');
            document.querySelectorAll('[data-refresh-preview]').forEach((button) => { button.disabled = false; });
            navigating = false;
            activeBankSelection = false;
            if (pendingBankSelection) {
                const next = pendingBankSelection;
                pendingBankSelection = null;
                void navigate(next.url, next.push, next.refreshed);
            }
        }
    }

    function drawChart(mode = 'cash') {
        if (!$('[data-cash-chart]')) return;
        const weeks = preview.weeks;
        const planned = weeks.map((w) => mode === 'cash' ? w.projected_ending_balance : w[mode === 'ar' ? 'planned_ar' : 'planned_ap']);
        const actual = weeks.map((w) => mode === 'cash' ? (w.actual_ar === null || w.actual_ap === null ? null : w.beginning_balance + w.actual_ar - w.actual_ap + w.funding) : w[mode === 'ar' ? 'actual_ar' : 'actual_ap']);
        const values = [...planned, ...actual].filter((v) => v !== null);
        const step = mode === 'cash' ? 500000000 : 250000000;
        const min = Math.max(0, Math.floor(Math.min(...values) * .9 / step) * step);
        const max = Math.ceil(Math.max(...values) * 1.1 / step) * step;
        const point = (value, index) => [55 + index * 143, 183 - ((value - min) / (max - min || 1)) * 145];
        let svg = '';
        for (let i = 0; i <= 4; i++) {
            const y = 183 - i * 36.25;
            svg += `<line x1="55" y1="${y}" x2="627" y2="${y}" stroke="#dfede4" stroke-width="1"/><text x="44" y="${y + 4}" text-anchor="end">${((min + (max - min) * i / 4) / 1e9).toLocaleString('id-ID', { maximumFractionDigits: 2 })} M</text>`;
        }
        const planPoints = planned.map(point);
        svg += `<path d="M${planPoints.map((p) => p.join(',')).join(' L')} L627,183 L55,183Z" fill="url(#cash-fill)"/>`;
        svg += `<path d="M${planPoints.map((p) => p.join(',')).join(' L')}" fill="none" stroke="#209951" stroke-width="2.2" stroke-dasharray="6 5"/>`;
        let actualPath = '';
        let continuous = false;
        actual.forEach((value, index) => {
            if (value === null) { continuous = false; return; }
            const [x, y] = point(value, index);
            actualPath += `${continuous ? ' L' : ' M'}${x},${y}`;
            continuous = true;
        });
        if (actualPath) svg += `<path d="${actualPath}" fill="none" stroke="#08753d" stroke-width="2.7"/>`;
        weeks.forEach((week, index) => {
            const [x, y] = planPoints[index];
            svg += `<circle data-chart-point="${index}" data-chart-mode="${mode}" cx="${x}" cy="${y}" r="4" fill="white" stroke="#209951" stroke-width="2" tabindex="0" role="img" aria-label="${esc(week.week_id)}, rencana ${esc(money(planned[index]))}, actual ${esc(money(actual[index]))}"/>`;
            if (actual[index] !== null) {
                const [ax, ay] = point(actual[index], index);
                svg += `<circle cx="${ax}" cy="${ay}" r="4" fill="#08753d" stroke="white" stroke-width="1.5"/>`;
            }
            svg += `<text x="${x}" y="206" text-anchor="middle">${esc(week.week_id.slice(5))}</text><text x="${x}" y="223" text-anchor="middle" style="font-size:9px">${esc(week.start.slice(8))}/${esc(week.start.slice(5, 7))}</text>`;
        });
        $('[data-chart-content]').innerHTML = svg;
        $('[data-cash-chart] svg').setAttribute('aria-label', `${mode === 'cash' ? 'Forecast kas' : mode === 'ar' ? 'Penerimaan AR' : 'Pembayaran AP'} contoh W46 sampai W50. Actual hanya tersedia pada W46.`);
        $('[data-chart-plan-label]').textContent = mode === 'cash' ? 'Forecast' : 'Rencana';
        document.querySelectorAll('[data-chart-mode]').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.chartMode === mode)));
    }

    function drawBudget(id) {
        const target = $('[data-budget-body]');
        if (!target) return;
        const w = preview.weeks.find((week) => week.week_id === id) || preview.weeks[0];
        const rows = [
            ['Penerimaan AR', w.budget_ar, w.actual_ar, w.ar_variance, w.status],
            ['Pembayaran AP', w.budget_ap, w.actual_ap, w.ap_variance, w.status],
            ['Net Cash Flow', w.budget_net_cash_flow, w.actual_net_cash_flow, w.actual_net_cash_flow === null ? null : w.actual_net_cash_flow - w.budget_net_cash_flow, w.status],
        ];
        target.innerHTML = rows.map(([label, budget, actual, variance, state]) => `<tr class="${label === 'Net Cash Flow' ? 'total-row' : ''}"><td>${esc(label)}</td><td>${money(budget)}</td><td class="${actual === null ? 'unavailable' : ''}">${money(actual)}</td><td class="${variance === null ? 'unavailable' : variance < 0 ? 'negative' : 'positive'}">${money(variance)}</td><td>${statusBadge(state)}</td></tr>`).join('') + `<tr><td>Saldo awal · ${esc(w.week_id)}</td><td>${money(w.beginning_balance)}</td><td colspan="3">Basis proyeksi · fixture</td></tr><tr><td>Proyeksi saldo akhir</td><td>${money(w.projected_ending_balance)}</td><td colspan="3">Forecast, bukan actual</td></tr>`;
    }

    function candidate() {
        return bankState?.selected ? preview.candidates[bankState.selected] || null : null;
    }

    function selectedRow() {
        return preview.transactions.find((row) => row.id === bankState?.selected) || null;
    }

    function allocations() {
        if (!bankState.selected) return {};
        if (!bankState.allocations[bankState.selected]) {
            bankState.allocations[bankState.selected] = Object.fromEntries((candidate()?.invoices || []).map((invoice) => [invoice.id, String(invoice.outstanding)]));
        }
        return bankState.allocations[bankState.selected];
    }

    function chooseRow(id) {
        bankState.selected = id;
        detailTab = 'allocation';
        renderBankRows();
        renderDetail();
        document.querySelector(`[data-select-transaction="${id}"]`)?.focus({ preventScroll: true });
    }

    function renderBankRows() {
        if (!$('[data-bank-rows]')) return;
        const filtered = preview.transactions.filter((row) => (!bankState.status || row.status === bankState.status) && (!bankState.direction || (bankState.direction === 'in' ? row.amount > 0 : row.amount < 0)) && `${row.description} ${row.reference} ${row.date} ${preview.candidates[row.id]?.document || ''}`.toLocaleLowerCase('id-ID').includes(bankState.query.toLocaleLowerCase('id-ID')));
        const pages = Math.max(1, Math.ceil(filtered.length / bankState.size));
        bankState.page = Math.min(bankState.page, pages);
        const start = (bankState.page - 1) * bankState.size;
        const rows = filtered.slice(start, start + bankState.size);
        if (!rows.some((row) => row.id === bankState.selected)) bankState.selected = rows[0]?.id || null;
        $('[data-bank-rows]').innerHTML = rows.map((row) => `<tr class="${row.id === bankState.selected ? 'selected' : ''}"><td><input type="radio" name="preview-transaction" value="${esc(row.id)}" data-select-transaction="${esc(row.id)}" aria-label="Pilih ${esc(row.description)}" ${row.id === bankState.selected ? 'checked' : ''}></td><td>${esc(row.date.slice(0, 6))}</td><td><button type="button" class="row-select" data-select-transaction="${esc(row.id)}">${esc(row.description)}</button></td><td>${esc(row.reference)}</td><td>${row.amount < 0 ? num(Math.abs(row.amount)) : '—'}</td><td>${row.amount > 0 ? num(row.amount) : '—'}</td><td>${statusBadge(row.status)}</td></tr>`).join('');
        $('[data-bank-count]').textContent = `${filtered.length} transaksi`;
        $('[data-bank-page-description]').textContent = filtered.length ? `${start + 1}–${start + rows.length} dari ${filtered.length} contoh` : '0 dari 0 contoh';
        $('[data-page-number]').textContent = bankState.page;
        $('[data-page-prev]').disabled = bankState.page <= 1;
        $('[data-page-next]').disabled = bankState.page >= pages;
        $('[data-bank-empty]').hidden = !!filtered.length;
    }

    function renderDetail() {
        const target = $('[data-matching-detail]');
        if (!target) return;
        const row = selectedRow();
        const match = candidate();
        $('[data-selected-count]').textContent = row ? '1' : '0';
        $('[data-selected-amount]').textContent = row ? money(Math.abs(row.amount)) : '—';
        $('[data-confidence]').hidden = !match;
        $('[data-show-evidence]').disabled = !row;
        if (match) $('[data-confidence]').innerHTML = `Skor contoh <b>${match.confidence}%</b>`;
        if (!row) {
            target.innerHTML = '<div class="premium-empty"><h3>Belum ada transaksi dipilih</h3><p>Reset filter atau pilih mutasi untuk meninjau bukti contoh.</p></div>';
            $('[data-save-scenario]').disabled = true;
            return;
        }
        const compare = `<div class="match-comparison"><div class="match-summary"><span class="match-direction">${row.amount > 0 ? '↓' : '↑'}</span><div><strong>Mutasi Bank · ${esc(row.bank)}</strong><p>${esc(row.date)} · ${esc(row.reference)}</p><b>${money(Math.abs(row.amount))}</b></div></div><span class="match-connector" aria-hidden="true">↔</span><div class="match-summary"><span class="match-direction">${match ? '↗' : '?'}</span><div><strong>${match ? 'Kandidat SAP · ' + esc(match.type) : 'Belum ada kandidat'}</strong><p>${match ? esc(match.document) + ' · ' + esc(match.partner) : 'Bukti sumber belum tersedia'}</p><b>${match ? money(match.amount) : '—'}</b></div></div></div>`;
        const tabs = `<div class="matching-detail-tabs" role="tablist" aria-label="Detail pencocokan">${[['allocation', 'Alokasi ke Invoice' + (match ? ` (${match.invoices.length})` : '')], ['evidence', 'Dokumen SAP'], ['confidence', 'Dasar Kecocokan'], ['history', 'Riwayat Lokal']].map(([id, label]) => `<button type="button" role="tab" id="detail-tab-${id}" data-detail-tab="${id}" aria-selected="${id === detailTab}" aria-controls="matching-tab-content" tabindex="${id === detailTab ? '0' : '-1'}">${esc(label)}</button>`).join('')}</div>`;
        let content = '';
        if (detailTab === 'allocation') {
            if (!match) content = '<div class="premium-empty"><h3>Belum ada invoice yang dapat dialokasikan</h3><p>Fixture ini tidak menyediakan kandidat untuk mutasi terpilih. Tidak ada pasangan yang dibuat otomatis.</p></div>';
            else {
                const values = allocations();
                content = `<div class="premium-table-scroll"><table class="allocation-table"><caption class="visually-hidden">Alokasi invoice simulasi. Nilai tidak disimpan ke ERP.</caption><thead><tr><th><span class="visually-hidden">Pilih invoice</span></th><th>No. Invoice</th><th>Outstanding (Rp)</th><th>Alokasi (Rp)</th><th>Status sumber</th></tr></thead><tbody>${match.invoices.map((invoice) => `<tr><td><input type="checkbox" data-invoice-check="${esc(invoice.id)}" aria-label="Alokasikan ${esc(invoice.id)}" ${Object.hasOwn(values, invoice.id) ? 'checked' : ''}></td><td>${esc(invoice.id)}<small style="display:block;color:#678573;font-size:8px">${esc(invoice.date)}</small></td><td>${num(invoice.outstanding)}</td><td><input type="number" min="0" max="${invoice.outstanding}" step="1" inputmode="numeric" data-allocation="${esc(invoice.id)}" aria-label="Nominal alokasi ${esc(invoice.id)}" aria-describedby="allocation-error" value="${esc(values[invoice.id] ?? '0')}" ${Object.hasOwn(values, invoice.id) ? '' : 'disabled'}></td><td>${statusBadge(invoice.status)}</td></tr>`).join('')}</tbody></table></div><div class="allocation-totals" data-allocation-totals><span>Total Alokasi <b data-allocation-total></b></span><span>Sisa Belum Dialokasikan <b data-allocation-remaining></b></span></div><div id="allocation-error" class="allocation-error" role="alert" hidden></div><div class="matching-recommendation"><span aria-hidden="true">✧</span><div><strong data-allocation-verdict>Alokasi contoh</strong><p>Skor ${match.confidence}% adalah ilustrasi fixture, bukan hasil matching engine. Nilai seimbang tidak membuktikan settlement atau approval.</p></div></div>`;
            }
        } else if (detailTab === 'evidence') {
            content = `<dl class="evidence-list"><dt>Sumber bank</dt><dd>${esc(row.id)} · ${esc(row.reference)} · ${esc(row.date)}</dd><dt>Dokumen kandidat</dt><dd>${match ? esc(match.document) + ' · ' + esc(match.type) : 'Belum tersedia'}</dd><dt>Partner</dt><dd>${match ? esc(match.partner) : 'Belum tersedia'}</dd><dt>Provenance</dt><dd>demo/public/app.js · data sintetis. Tidak ada pembacaan SAP live, journal ID terverifikasi, atau dokumen asli.</dd></dl>`;
        } else if (detailTab === 'confidence') {
            content = match ? `<div class="evidence-list"><strong>Skor ilustratif ${match.confidence}%</strong><ul class="confidence-reasons">${match.reasons.map((reason) => `<li>${esc(reason)}</li>`).join('')}</ul><p>Ini penjelasan contoh presentasi. Source isolation, cutoff, currency dan outstanding harus diverifikasi oleh layanan bisnis sebelum approval.</p></div>` : '<div class="premium-empty"><h3>Confidence belum tersedia</h3><p>Tidak ada kandidat pada fixture ini. Skor tidak diasumsikan nol atau 100%.</p></div>';
        } else {
            const events = history.filter((item) => item.transaction === row.id);
            content = events.length ? `<ol class="local-history">${events.map((item) => `<li>${esc(item.message)}</li>`).join('')}</ol><p class="card-footnote">Riwayat sesi browser, bukan audit finansial immutable.</p>` : '<div class="premium-empty"><h3>Belum ada perubahan lokal</h3><p>Interaksi skenario dicatat di memori tab ini; bukan audit approval FAROS.</p></div>';
        }
        target.innerHTML = compare + tabs + `<div class="matching-detail-content" id="matching-tab-content" role="tabpanel" aria-labelledby="detail-tab-${detailTab}">${content}</div>`;
        updateTotals();
    }

    function evaluateAllocations() {
        const row = selectedRow();
        const match = candidate();
        const values = match ? allocations() : {};
        let total = 0;
        let error = '';
        const invalid = [];
        for (const invoice of match?.invoices || []) {
            if (!Object.hasOwn(values, invoice.id)) continue;
            const raw = values[invoice.id];
            const amount = Number(raw);
            if (String(raw).trim() === '' || !Number.isSafeInteger(amount) || amount < 0 || amount > invoice.outstanding) {
                error = 'Alokasi harus berupa rupiah bulat, tidak negatif, dan tidak melebihi outstanding invoice.';
                invalid.push(invoice.id);
            } else total += amount;
        }
        if (row && total > Math.abs(row.amount)) error = 'Total alokasi melebihi nominal mutasi bank.';
        return { valid: !!match && !error, total, remaining: row ? Math.abs(row.amount) - total : null, error, invalid };
    }

    function updateTotals() {
        const result = evaluateAllocations();
        $('[data-save-scenario]').disabled = !result.valid;
        if (!$('[data-allocation-total]')) return;
        $('[data-allocation-total]').textContent = result.error ? 'Periksa alokasi' : money(result.total);
        $('[data-allocation-remaining]').textContent = result.error ? 'Belum valid' : money(result.remaining);
        $('[data-allocation-totals]').classList.toggle('has-difference', !!result.error || result.remaining !== 0);
        $('[data-allocation-verdict]').textContent = result.error ? 'Perbaiki nominal sebelum menyimpan skenario' : result.remaining === 0 ? 'Alokasi simulasi seimbang' : 'Masih ada sisa yang perlu ditinjau';
        $('#allocation-error').textContent = result.error;
        $('#allocation-error').hidden = !result.error;
        document.querySelectorAll('[data-allocation]').forEach((input) => input.setAttribute('aria-invalid', String(result.invalid.includes(input.dataset.allocation))));
    }

    function resetFilters() {
        Object.assign(bankState, { query: '', status: '', direction: '', page: 1 });
        $('[data-bank-query]').value = '';
        $('[data-bank-status]').value = '';
        $('[data-bank-direction]').value = '';
        renderBankRows(); renderDetail();
    }

    document.addEventListener('faros:source-change',event=>navigate(event.detail.form.action,true,false,event.detail.form));

    function initialize() {
        preview = JSON.parse($('#premium-preview-data').textContent);
        // UI-01 only: also mount after partial navigation from the preserved Bank page.
        const dashboard = $('[data-dashboard-v3]');
        if (dashboard) {
            const data = preview;
            import(dashboard.dataset.dashboardModule).then(({ mount }) => {
                if (dashboard.isConnected) mount(dashboard, data);
            }).catch(() => {
                if (dashboard.isConnected) requestState('Komponen Dashboard gagal dimuat. Muat ulang untuk mencoba lagi.', true);
            });
        }
        const statements = $('[data-statements-v3]');
        if (statements) {
            import(statements.dataset.statementsModule).then(({ mount }) => {
                if (statements.isConnected) mount(statements, JSON.parse($('#statement-preview-data').textContent));
            }).catch(() => {
                if (statements.isConnected) { retryUrl = location.href; requestState('Komponen Rekening Koran gagal dimuat. Coba lagi untuk memulihkan tampilan.', true); }
            });
        }
        const bank = $('[data-bank-v3]');
        if (bank) {
            const data = preview;
            import(bank.dataset.bankModule).then(({ mount }) => {
                if (bank.isConnected) mount(bank, data);
            }).catch(() => {
                if (bank.isConnected) { retryUrl = location.href; requestState('Komponen Bank gagal dimuat. Coba lagi untuk memulihkan tampilan.', true); }
            });
        }
        const ar = $('[data-ar-v3]');
        if (ar) {
            import(ar.dataset.arModule).then(({ mount }) => {
                if (ar.isConnected) mount(ar, JSON.parse($('#ar-preview-data').textContent));
            }).catch(() => {
                if (ar.isConnected) { retryUrl = location.href; requestState('Komponen AR gagal dimuat. Coba lagi untuk memulihkan tampilan.', true); }
            });
        }
        const ap = $('[data-ap-v3]');
        if (ap) {
            import(ap.dataset.apModule).then(({ mount }) => {
                if (ap.isConnected) mount(ap, JSON.parse($('#ap-preview-data').textContent));
            }).catch(() => {
                if (ap.isConnected) { retryUrl = location.href; requestState('Komponen AP gagal dimuat. Coba lagi untuk memulihkan tampilan.', true); }
            });
        }
        const wc = $('[data-wc-v3]');
        if (wc) {
            import(wc.dataset.wcModule).then(({ mount }) => {
                if (wc.isConnected) mount(wc, JSON.parse($('#wc-preview-data').textContent));
            }).catch(() => {
                if (wc.isConnected) { retryUrl = location.href; requestState('Komponen Working Capital gagal dimuat. Coba lagi untuk memulihkan tampilan.', true); }
            });
        }
        const control = $('[data-control-v3]');
        if (control) {
            import(control.dataset.controlModule).then(({ mount }) => {
                if (control.isConnected) mount(control);
            }).catch(() => {
                if (control.isConnected) { retryUrl = location.href; requestState('Komponen Otorisasi & Audit gagal dimuat. Coba lagi.', true); }
            });
        }
        if ($('[data-cash-chart]')) { drawChart(); drawBudget(preview.weeks[0].week_id); }
        if ($('[data-bank-workspace]')) {
            bankState ||= { selected: null, status: '', direction: '', query: '', page: 1, size: 8, allocations: Object.create(null) };
            const params = new URLSearchParams(location.search);
            if (params.has('q')) bankState.query = params.get('q');
            if (params.has('status')) bankState.status = ['Matched', 'Review', 'Unmatched', 'Transfer'].includes(params.get('status')) ? params.get('status') : '';
            $('[data-bank-query]').value = bankState.query;
            $('[data-bank-status]').value = bankState.status;
            $('[data-bank-direction]').value = bankState.direction;
            $('[data-bank-page-size]').value = bankState.size;
            detailTab = 'allocation';
            renderBankRows(); renderDetail();
        }
    }

    document.addEventListener('click', (event) => {
        const target = event.target.closest('button,a,input');
        if (!target) return;
        if (target.matches('[data-dismiss-toast]')) { $('[data-preview-toast]').hidden = true; return; }
        if (!target.matches('[data-save-scenario]')) $('[data-preview-toast]').hidden = true;
        const link = target.closest('a[data-premium-nav]');
        if (link && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey && event.button === 0) { event.preventDefault(); navigate(link.href); return; }
        if (target.matches('[data-alerts-toggle]')) {
            const notice = $('[data-preview-notice]'); notice.hidden = !notice.hidden;
            target.setAttribute('aria-expanded', String(!notice.hidden));
        }
        if (target.matches('[data-refresh-preview]')) navigate(location.href, false, true);
        if (target.matches('[data-retry-preview]')) navigate(retryUrl, true, true);
        if (target.matches('[data-chart-mode]')) drawChart(target.dataset.chartMode);
        if (target.matches('[data-select-transaction]')) chooseRow(target.dataset.selectTransaction);
        if (target.matches('[data-detail-tab]')) { detailTab = target.dataset.detailTab; renderDetail(); $(`#detail-tab-${detailTab}`).focus({ preventScroll: true }); }
        if (target.matches('[data-show-evidence]')) { detailTab = 'evidence'; renderDetail(); $('#detail-tab-evidence').focus({ preventScroll: true }); }
        if (target.matches('[data-page-prev],[data-page-next]')) { bankState.page += target.hasAttribute('data-page-next') ? 1 : -1; renderBankRows(); renderDetail(); }
        if (target.matches('[data-reset-filters]')) resetFilters();
        if (target.matches('[data-save-scenario]') && !target.disabled) {
            const result = evaluateAllocations();
            if (!result.valid) return;
            target.disabled = true;
            try {
                const payload = JSON.stringify({ fixture_type: preview.fixture_type, transaction: bankState.selected, allocations: allocations(), remaining: result.remaining, status: 'LOCAL_SCENARIO_ONLY' });
                if (payload === lastSavedScenario) { toast('Skenario ini sudah tersimpan di tab browser. Tidak ada penyimpanan ganda.'); return; }
                sessionStorage.setItem('faros.premium.synthetic-scenario.v1', payload);
                lastSavedScenario = payload;
                history.push({ transaction: bankState.selected, message: `Skenario lokal disimpan: alokasi ${money(result.total)}, sisa ${money(result.remaining)}. Tidak dikirim ke FAROS/SAP.` });
                toast('Skenario sintetis tersimpan di tab browser ini. Tidak mengubah FAROS atau SAP.');
            } catch (error) { toast('Skenario tidak tersimpan: penyimpanan browser tidak tersedia. Coba lagi setelah izin penyimpanan diperbaiki.', true); }
            finally { target.disabled = false; }
        }
    });

    document.addEventListener('input', (event) => {
        if (event.target.matches('[data-bank-query]')) { bankState.query = event.target.value; bankState.page = 1; renderBankRows(); renderDetail(); }
        if (event.target.matches('[data-allocation]')) {
            allocations()[event.target.dataset.allocation] = event.target.value;
            updateTotals();
        }
    });
    document.addEventListener('change', (event) => {
        const input = event.target;
        if (input.matches('[data-select-transaction]') && input.checked) chooseRow(input.dataset.selectTransaction);
        if (input.matches('[data-budget-week]')) drawBudget(input.value);
        if (input.matches('[data-bank-status],[data-bank-direction],[data-bank-page-size]')) {
            if (input.matches('[data-bank-status]')) bankState.status = input.value;
            if (input.matches('[data-bank-direction]')) bankState.direction = input.value;
            if (input.matches('[data-bank-page-size]')) bankState.size = Number(input.value);
            bankState.page = 1; renderBankRows(); renderDetail();
        }
        if (input.matches('[data-invoice-check]')) {
            const id = input.dataset.invoiceCheck;
            if (input.checked) allocations()[id] = String(candidate().invoices.find((invoice) => invoice.id === id).outstanding);
            else delete allocations()[id];
            history.push({ transaction: bankState.selected, message: `${id}: ${input.checked ? 'ditambahkan ke' : 'dilepas dari'} alokasi simulasi.` });
            renderDetail();
            document.querySelector(`[data-invoice-check="${id}"]`)?.focus({ preventScroll: true });
        }
    });
    document.addEventListener('reset', (event) => { if (event.target.matches('[data-bank-filters]')) { event.preventDefault(); resetFilters(); } });
    document.addEventListener('submit', (event) => {
        if (event.target.matches('[data-bank-filters]')) event.preventDefault();
        if (event.target.matches('[data-preview-search]')) {
            event.preventDefault();
            const bankUrl = document.querySelector('.premium-nav[href*="/workspace/bank"]').href;
            navigate(bankUrl + '?' + new URLSearchParams({ q: new FormData(event.target).get('q') }));
        }
    });
    document.addEventListener('keydown', (event) => {
        if (!event.target.matches('[data-detail-tab]')) return;
        const tabs = [...document.querySelectorAll('[data-detail-tab]')];
        const index = tabs.indexOf(event.target);
        let next;
        if (event.key === 'ArrowRight') next = tabs[(index + 1) % tabs.length];
        if (event.key === 'ArrowLeft') next = tabs[(index + tabs.length - 1) % tabs.length];
        if (event.key === 'Home') next = tabs[0];
        if (event.key === 'End') next = tabs.at(-1);
        if (next) { event.preventDefault(); next.click(); }
    });

    function chartTooltip(event) {
        if (!event.target.matches('[data-chart-point]')) return;
        const index = Number(event.target.dataset.chartPoint);
        const mode = event.target.dataset.chartMode;
        const w = preview.weeks[index];
        const plan = mode === 'cash' ? w.projected_ending_balance : w[mode === 'ar' ? 'planned_ar' : 'planned_ap'];
        const actual = mode === 'cash' ? w.actual_ar === null || w.actual_ap === null ? null : w.beginning_balance + w.actual_ar - w.actual_ap + w.funding : w[mode === 'ar' ? 'actual_ar' : 'actual_ap'];
        const box = $('[data-chart-tooltip]');
        const parent = $('[data-cash-chart]').getBoundingClientRect();
        const point = event.target.getBoundingClientRect();
        box.innerHTML = `<strong>${esc(w.week_id)} · contoh</strong>Rencana: ${money(plan)}<br>Actual: ${money(actual)}`;
        box.style.left = Math.max(0, Math.min(point.left - parent.left, parent.width - 175)) + 'px';
        box.style.top = Math.max(0, point.top - parent.top - 67) + 'px';
        box.hidden = false;
    }
    document.addEventListener('pointerover', chartTooltip);
    document.addEventListener('focusin', chartTooltip);
    document.addEventListener('pointerout', (event) => { if (event.target.matches('[data-chart-point]')) $('[data-chart-tooltip]').hidden = true; });
    document.addEventListener('focusout', (event) => { if (event.target.matches('[data-chart-point]')) $('[data-chart-tooltip]').hidden = true; });
    window.addEventListener('popstate', () => { if ($('#premium-shell')) navigate(location.href, false); });
    initialize();
})();
