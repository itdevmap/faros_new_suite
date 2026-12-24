/* Unsaved document choices only. Server resolves IDs and revalidates every financial stage. */
const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
export const rawMoney = value => {
    if (!/^\d{1,16}(?:\.\d{1,4})?$/.test(String(value))) return null;
    const [whole, fraction = ''] = String(value).split('.');
    return BigInt(whole) * 10000n + BigInt(fraction.padEnd(4, '0'));
};
export const inputMoney = value => {
    const text = String(value).trim();
    if (!/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d{1,4})?$/.test(text)) return null;
    return rawMoney(text.replaceAll('.', '').replace(',', '.'));
};
const plain = value => `${value / 10000n}.${(value % 10000n).toString().padStart(4, '0')}`;
const signedMoney = value => String(value).startsWith('-') ? -(rawMoney(String(value).slice(1)) ?? 0n) : rawMoney(value);
export const formatMoney = value => {
    const digits = (value < 0n ? -value : value).toString().padStart(5, '0');
    const fraction = digits.slice(-4).replace(/0+$/, '');
    return (value < 0n ? '−' : '') + digits.slice(0, -4).replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (fraction ? ',' + fraction : '');
};

export function mountBankDocuments(root) {
    const form = root.querySelector('[data-bank-document-allocation]');
    if (!form || form.dataset.mounted) return;
    form.dataset.mounted = 'true';
    const section = form.closest('[data-multiple-allocation]');
    const disclosure = section.closest('[data-bank-allocation-disclosure]');
    const $ = selector => section.querySelector(selector);
    const catalog = new Map(), selected = new Map();
    const picker = $('[data-ma-picker]'), detail = $('[data-ma-detail]'), bankPicker = $('[data-ma-bank-picker]');
    const banks = new Map([[form.dataset.bank, {
        label: form.dataset.bankLabel, signed: signedMoney(form.dataset.bankSigned), remaining: rawMoney(form.dataset.bankRemaining),
    }]]);
    let bankId = form.dataset.bank;
    let page = 1, totalPages = 1, loading = false, submitting = false, requestId = 0, controller;
    let bankPage = 1, bankRequest;
    let detailSequence = 0;
    const current = () => root.isConnected && document.querySelector('[data-bank-document-allocation]') === form;
    const currency = form.dataset.currency === 'IDR' ? 'Rp ' : form.dataset.currency + ' ';
    function feedback(text = '', error = true) {
        for (const selector of ['[data-ma-error]', '[data-ma-picker-error]']) {
            const message = $(selector);
            message.textContent = text;
            message.hidden = !text;
            message.classList.toggle('error', error);
        }
    }
    const keyFor = id => `${bankId}|${id}`;
    const rowFor = key => catalog.get(key.split('|')[1]);
    const bankFor = key => key.split('|')[0];
    const cashDirection = amount => amount < 0n ? -1n : 1n;
    const selectable = row => !row.unavailable || row.support_only_available;
    function totals() {
        let error = '', difference = false;
        const groups = new Map(), byDocument = new Map(), byBank = new Map();
        const cashLegs = new Set(), supportLegs = new Set(), cashBanks = new Set(), supportBanks = new Set();
        for (const [key, input] of selected) {
            const id = bankFor(key), row = rowFor(key), value = inputMoney(input), cap = rawMoney(row.remaining);
            const support = value === 0n && row.support_only_available;
            if (value === null || cap === null || (!support && (value <= 0n || row.unavailable))) {
                error = 'Isi nominal positif untuk alokasi kas. Gunakan 0 hanya untuk invoice pendukung.';
            }
            if (value === null) continue;
            const signed = cashDirection(signedMoney(row.signed)) * value;
            byBank.set(id, (byBank.get(id) ?? 0n) + signed);
            groups.set(row.gl_key, (groups.get(row.gl_key) || 0n) + value);
            byDocument.set(row.id, (byDocument.get(row.id) || 0n) + value);
            if (support) {
                if (row.support_reference) supportBanks.add(id);
                else supportLegs.add(id + '|' + row.gl_key);
            }
            if (value > 0n) {
                cashLegs.add(id + '|' + row.gl_key);
                cashBanks.add(id);
            }
            if (groups.get(row.gl_key) > rawMoney(row.gl_remaining) || (value > 0n && byDocument.get(row.id) > cap)) {
                error = 'Jumlah pilihan melampaui kapasitas jurnal atau dokumen. Kurangi nominal pada baris yang memakai GL yang sama.';
            }
        }
        if ([...supportLegs].some(leg => !cashLegs.has(leg)) || [...supportBanks].some(id => !cashBanks.has(id))) {
            error = 'Invoice pendukung perlu alokasi kas yang terkait pada mutasi yang sama.';
        }
        const remaining = new Map();
        for (const [id, net] of byBank) {
            const bank = banks.get(id);
            if (bank.remaining === null || bank.signed === null) { error = 'Kapasitas mutasi belum tersedia.'; continue; }
            const direction = cashDirection(bank.signed);
            remaining.set(id, direction * bank.remaining - net);
            if (net * direction <= 0n || net * direction > bank.remaining) difference = true;
        }
        return {error, difference, remaining};
    }
    function update() {
        const {error, difference, remaining} = totals();
        const residuals = $('[data-ma-remaining]');
        residuals.replaceChildren();
        if (!remaining.size) {
            const bank = banks.get(bankId);
            residuals.textContent = bank.remaining === null ? '—' : currency + formatMoney(cashDirection(bank.signed) * bank.remaining);
        }
        for (const [id, residual] of remaining) {
            const line = document.createElement('small');
            const label = remaining.size > 1 ? banks.get(id).label + ' · ' : '';
            line.textContent = `${label}${currency}${residual > 0n ? '+' : ''}${formatMoney(residual)}`;
            residuals.append(line);
        }
        const note = $('[data-ma-note]');
        note.textContent = error || (difference ? 'Alokasi ini akan dicatat sebagai selisih.' : '');
        note.hidden = !note.textContent;
        $('[data-ma-save]').disabled = loading || submitting || !!error || !selected.size;
        const inputs = $('[data-ma-inputs]'); inputs.replaceChildren();
        [...selected].forEach(([key, input], index) => {
            const value = inputMoney(input);
            if (value === null) return;
            for (const [fieldName, text] of [['document_id', rowFor(key).id], ['bank_transaction_id', bankFor(key)], ['amount', plain(value)]]) {
                const field = document.createElement('input');field.type = 'hidden';field.name = `manual_allocations[${index}][${fieldName}]`;field.value = text;inputs.append(field);
            }
        });
    }
    function check(key) {
        const row = rowFor(key);
        return `<input type="checkbox" data-ma-check="${esc(key)}" aria-label="Alokasikan ${esc(row.document)}" ${selected.has(key) ? 'checked' : ''} ${!selectable(row) || loading ? 'disabled' : ''}>`;
    }
    function render() {
        $('[data-ma-rows]').innerHTML = [...selected].map(([key, value]) => {
            const row = rowFor(key);
            const journal = row.gl_key ? 'GL ' + row.gl_key : 'Pendukung';
            return `<tr><td>${esc(banks.get(bankFor(key)).label)}</td>
                <td><button type="button" class="ma-doc-link" data-ma-document="${esc(row.id)}">${esc(row.document)}</button><small>${esc(journal)}</small></td>
                <td><label class="ma-amount"><input type="text" inputmode="decimal" data-ma-amount="${esc(key)}" aria-label="Alokasi ${esc(row.document)}" value="${esc(value)}" autocomplete="off"></label></td>
                <td><button type="button" class="ma-remove" data-ma-remove="${esc(key)}" aria-label="Hapus ${esc(row.document)}">×</button></td></tr>`;
        }).join('') || '<tr><td colspan="4" class="ops-empty">Belum ada alokasi.</td></tr>';
        section.querySelectorAll('[data-ma-picker-rows] [data-ma-check]').forEach(c => { c.checked = selected.has(c.dataset.maCheck);c.disabled = !selectable(rowFor(c.dataset.maCheck)) || loading; });
        update();
    }
    function toggle(key, checked) {
        const row = rowFor(key);
        if (!row || !selectable(row) || submitting) return;
        if (!checked) selected.delete(key);
        else {
            if (selected.size >= 100) { feedback('Maksimal 100 dokumen per alokasi.'); return; }
            let glUsed = 0n, docUsed = 0n;
            for (const [other, input] of selected) {
                const amount = inputMoney(input) ?? 0n;
                if (rowFor(other).gl_key === row.gl_key) glUsed += amount;
                if (rowFor(other).id === row.id) docUsed += amount;
            }
            const cap = [(rawMoney(row.remaining) ?? 0n) - docUsed, (rawMoney(row.gl_remaining) ?? 0n) - glUsed].reduce((a, b) => a < b ? a : b);
            const bank = banks.get(bankFor(key)), direction = cashDirection(bank.signed), remainder = totals().remaining.get(bankFor(key));
            const room = remainder === undefined ? bank.remaining : remainder * direction;
            const amount = cashDirection(signedMoney(row.signed)) === direction && room !== null && room < cap ? room : cap;
            if (amount <= 0n && !row.support_only_available) { feedback('Kapasitas habis. Kurangi alokasi lain atau pilih mutasi yang masih bersisa.'); render(); return; }
            selected.set(key, formatMoney(amount > 0n ? amount : 0n));
        }
        feedback(); render();
        (picker.open ? picker : form).querySelector(`[data-ma-check="${key}"]`)?.focus({preventScroll:true});
    }
    function applyGroupSelection(data) {
        if (!Array.isArray(data.group_selection) || !data.group_selection.length || !Array.isArray(data.group_banks)) throw new Error('Rincian grup belum lengkap.');
        const nextCatalog = new Map(catalog), nextBanks = new Map(banks), nextSelected = new Map(selected), seen = new Set();
        for (const row of data.rows) nextCatalog.set(row.id, row);
        for (const bank of data.group_banks) {
            const signed = signedMoney(bank.signed), remaining = rawMoney(bank.remaining);
            if (signed === null || remaining === null) throw new Error('Kapasitas mutasi grup belum tersedia.');
            nextBanks.set(bank.id, {label:bank.label, signed, remaining});
        }
        for (const leg of data.group_selection) {
            const key = `${leg.bank_transaction_id}|${leg.document_id}`, row = nextCatalog.get(leg.document_id), amount = rawMoney(leg.amount);
            if (!row || row.unavailable || !nextBanks.has(leg.bank_transaction_id) || amount === null || amount <= 0n || seen.has(key)) throw new Error('Sebagian anggota grup tidak tersedia.');
            seen.add(key);
            if (nextSelected.has(key) && inputMoney(nextSelected.get(key)) !== amount) throw new Error('Nominal grup berbeda dari pilihan Anda. Hapus atau sesuaikan pilihan tersebut dahulu.');
            nextSelected.set(key, formatMoney(amount));
        }
        if (nextSelected.size > 100) throw new Error('Maksimal 100 dokumen per alokasi.');
        const glUsed = new Map(), docUsed = new Map();
        for (const [key, input] of nextSelected) {
            const row = nextCatalog.get(key.split('|')[1]), amount = inputMoney(input);
            if (!row || amount === null) throw new Error('Periksa pilihan alokasi yang sudah Anda isi.');
            glUsed.set(row.gl_key, (glUsed.get(row.gl_key) ?? 0n) + amount);
            docUsed.set(row.id, (docUsed.get(row.id) ?? 0n) + amount);
            if (rawMoney(row.gl_remaining) === null || rawMoney(row.remaining) === null || glUsed.get(row.gl_key) > rawMoney(row.gl_remaining) || docUsed.get(row.id) > rawMoney(row.remaining)) throw new Error('Grup bertabrakan dengan kapasitas pilihan alokasi Anda. Pilihan sebelumnya tetap tersimpan.');
        }
        // Commit all legs together only after the complete response and existing choices pass.
        for (const [target, next] of [[catalog,nextCatalog],[banks,nextBanks],[selected,nextSelected]]) {
            target.clear();for (const [key, value] of next) target.set(key, value);
        }
    }
    async function load({query = '', type = '', targetPage = 1, useGl = null, groupCandidate = null} = {}) {
        controller?.abort(); controller = new AbortController();const own = ++requestId;
        loading = true;feedback(groupCandidate ? 'Memuat anggota grup…' : '', false);$('[data-ma-loading]').hidden = false;form.setAttribute('aria-busy', 'true');render();
        const privateSearch = !!query;
        const url = new URL(privateSearch ? form.dataset.searchUrl : form.dataset.catalogUrl, location.origin);
        const parameters = new URLSearchParams({account_id:form.dataset.account,snapshot_id:form.dataset.snapshot,bank_transaction_id:bankId,cutoff:form.dataset.cutoff,type,page:String(targetPage),manual:'1'});
        if (groupCandidate) parameters.set('group_candidate',groupCandidate);
        const options = {credentials:'same-origin', cache:'no-store', headers:{Accept:'application/json'}, signal:controller.signal};
        if (privateSearch) {
            parameters.set('q',query);parameters.set('_source_revision',form.dataset.sourceRevision);
            parameters.set('_token',form.querySelector('[name=_token]').value);
            options.method='POST';options.headers['Content-Type']='application/x-www-form-urlencoded';options.body=parameters;
        } else url.search=parameters.toString();
        const activeController = controller;
        const preparationDeadline = Date.now() + 600000;
        // A worker may legitimately spend several minutes authenticating a large source.
        // Bound each HTTP request separately; do not abort healthy 202 preparation at 60s.
        const waitForVisible = () => new Promise((resolve, reject) => {
            if (!document.hidden) { resolve(); return; }
            const clean = () => { document.removeEventListener('visibilitychange', visible); activeController.signal.removeEventListener('abort', aborted); };
            const visible = () => { if (!document.hidden) { clean(); resolve(); } };
            const aborted = () => { clean(); reject(new DOMException('Cancelled', 'AbortError')); };
            if (activeController.signal.aborted) { reject(new DOMException('Cancelled', 'AbortError')); return; }
            document.addEventListener('visibilitychange', visible);
            activeController.signal.addEventListener('abort', aborted, {once:true});
        });
        try {
            let response, data, attempts = 0;
            do {
                await waitForVisible();
                if (!current() || own !== requestId) return;
                if (Date.now() >= preparationDeadline) throw new Error('Persiapan bukti belum selesai. Periksa status worker rekonsiliasi, lalu coba lagi. Pilihan alokasi tetap tersimpan.');
                response = await fetch(url, {...options, signal:AbortSignal.any([activeController.signal, AbortSignal.timeout(20000)])});
                if (response.status === 409) throw new Error('Sumber berubah. Muat ulang halaman sebelum memilih dokumen.');
                data = await response.json();
                if (!current() || own !== requestId) return;
                if (!response.ok) throw new Error(data.message || 'Dokumen belum dapat dimuat. Periksa sumber dan hak akses.');
                if (form.dataset.sourceRevision && data.source_revision !== form.dataset.sourceRevision) throw new Error('Sumber berubah. Muat ulang halaman sebelum memilih dokumen.');
                if (response.status === 202 && data.pending) {
                    feedback('Bukti sumber sedang disiapkan oleh worker. Dokumen akan muncul otomatis.', false);
                    if (++attempts > 240) throw new Error('Bukti belum siap. Pastikan worker rekonsiliasi aktif, lalu coba lagi. Pilihan alokasi tetap tersimpan.');
                    await new Promise(resolve => setTimeout(resolve, 2000));
                    if (!current() || own !== requestId) return;
                    if (activeController.signal.aborted) throw new DOMException('Preparation timed out', 'AbortError');
                }
            } while (response.status === 202 && data.pending);
            if (!Array.isArray(data.rows)) throw new Error(data.message || 'Dokumen belum dapat dimuat. Periksa sumber dan hak akses.');
            if (groupCandidate) applyGroupSelection(data);
            feedback();
            Object.assign(banks.get(bankId), {remaining:rawMoney(data.bank_remaining), signed:signedMoney(data.bank_signed)});
            page = data.page;totalPages = Math.max(1, Math.ceil(data.total / data.per_page));
            data.rows.forEach(row => catalog.set(row.id, row));
            $('[data-ma-picker-rows]').innerHTML = data.rows.length ? data.rows.map(row => `<tr><td>${check(keyFor(row.id))}</td><td><button type="button" class="ma-doc-link" data-ma-document="${esc(row.id)}">${esc(row.document)} ↗</button><small>${esc(row.date)}</small></td><td>${esc(row.type)}<small>${esc(row.partner_label || row.partner || '—')}</small></td><td class="ma-number">${rawMoney(row.amount) === null ? 'Belum tersedia' : formatMoney(cashDirection(signedMoney(row.signed)) * rawMoney(row.amount))}</td><td>${esc(row.unavailable || (row.parent_document ? 'Melalui '+row.parent_document : 'Baris bank '+row.gl_key))}</td></tr>`).join('') : '<tr><td colspan="5" class="ops-empty">Tidak ada dokumen dalam filter ini.</td></tr>';
            $('[data-ma-page]').textContent = `Halaman ${page}/${totalPages} · ${data.total} dokumen`;
            $('[data-ma-prev]').disabled = page <= 1;$('[data-ma-next]').disabled = page >= totalPages;
            if (useGl) { const row = data.rows.find(row => row.gl_key === useGl && row.role === 'parent' && !row.unavailable);if(row){toggle(keyFor(row.id),true);}else{feedback('Baris GL kandidat belum tersedia.');} }
        } catch (error) {
            if (own === requestId && current()) { feedback(['AbortError','TimeoutError'].includes(error.name) ? 'Permintaan dokumen terlalu lama. Coba cari lagi.' : error instanceof SyntaxError ? 'Sesi berubah. Muat ulang halaman.' : error instanceof TypeError ? 'Koneksi dokumen terputus. Coba cari lagi.' : error.message); }
        } finally {
            if (own === requestId && current()) { loading = false;$('[data-ma-loading]').hidden = true;form.removeAttribute('aria-busy');render(); }
        }
    }
    async function loadBanks(targetPage = 1) {
        bankRequest?.abort();
        const request = new AbortController();
        bankRequest = request;
        const results = $('[data-ma-bank-rows]');
        results.textContent = 'Memuat mutasi bank…';
        $('[data-ma-bank-prev]').disabled = $('[data-ma-bank-next]').disabled = true;
        const body = new URLSearchParams({
            account_id: form.dataset.account, snapshot_id: form.dataset.snapshot, cutoff: form.dataset.cutoff,
            page: String(targetPage), q: $('[data-ma-bank-query]').value.trim(),
            _source_revision: form.dataset.sourceRevision, _token: form.querySelector('[name=_token]').value,
        });
        try {
            const response = await fetch(form.dataset.mutationsUrl, {
                method: 'POST', body, credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json'},
                signal: AbortSignal.any([request.signal, AbortSignal.timeout(20000)]),
            });
            if (!response.ok) throw new Error('Mutasi belum dapat dimuat. Periksa sumber atau muat ulang halaman.');
            const data = await response.json();
            if (request.signal.aborted || !current()) return;
            if (data.source_revision !== (form.dataset.sourceRevision || null)) throw new Error('Sumber berubah. Muat ulang halaman.');
            bankPage = data.page;
            results.innerHTML = data.rows.map(row => {
                const reference = row.reference || '#' + row.id.slice(0, 8);
                const label = row.date + ' · ' + (reference.length > 24 ? reference.slice(0, 23) + '…' : reference);
                banks.set(row.id, {label, signed:signedMoney(row.signed), remaining:rawMoney(row.remaining)});
                return `<button type="button" class="control-button" data-ma-select-bank="${esc(row.id)}" ${rawMoney(row.remaining) <= 0n && row.id !== bankId ? 'disabled' : ''}><span>${esc(row.date + ' · ' + (row.reference || row.description))}</span><small>${currency + formatMoney(signedMoney(row.signed))} · Sisa ${currency + formatMoney(rawMoney(row.remaining))}</small></button>`;
            }).join('') || 'Tidak ada mutasi pada filter ini.';
            $('[data-ma-bank-page]').textContent = `Halaman ${bankPage}`;
            $('[data-ma-bank-prev]').disabled = bankPage <= 1;
            $('[data-ma-bank-next]').disabled = !data.more;
        } catch (error) {
            if (!request.signal.aborted && current()) results.textContent = error.message;
        }
    }
    section.addEventListener('change', event => {
        if (event.target.matches('[data-ma-check]')) toggle(event.target.dataset.maCheck, event.target.checked);
    });
    section.addEventListener('input', event => { if(event.target.matches('[data-ma-amount]')) { selected.set(event.target.dataset.maAmount,event.target.value);update(); } });
    section.addEventListener('click', event => {
        const button = event.target.closest('button');if(!button)return;
        if (button.matches('[data-ma-choose-bank]')) { bankPicker.showModal();$('[data-ma-bank-query]').focus();void loadBanks(); }
        if (button.matches('[data-ma-bank-close]')) bankPicker.close();
        if (button.matches('[data-ma-bank-search],[data-ma-bank-prev],[data-ma-bank-next]')) {
            void loadBanks(button.matches('[data-ma-bank-prev]') ? bankPage - 1 : button.matches('[data-ma-bank-next]') ? bankPage + 1 : 1);
        }
        if (button.matches('[data-ma-select-bank]')) {
            controller?.abort();
            requestId++;
            loading = false;
            bankId = button.dataset.maSelectBank;
            $('[data-ma-bank-label]').textContent = banks.get(bankId).label;
            bankPicker.close();$('[data-ma-picker-rows]').replaceChildren();$('[data-ma-loading]').hidden = true;
            form.removeAttribute('aria-busy');feedback();
            $('[data-ma-choose-bank]').focus();render();
        }
        if(button.matches('[data-ma-add]')) { picker.showModal();$('[data-ma-query]').focus();void load({query:$('[data-ma-query]').value.trim(),type:$('[data-ma-type]').value}); }
        if(button.matches('[data-ma-close]')) { picker.close();$('[data-ma-add]').focus(); }
        if(button.matches('[data-ma-search],[data-ma-prev],[data-ma-next]')) void load({query:$('[data-ma-query]').value.trim(),type:$('[data-ma-type]').value,targetPage:button.matches('[data-ma-prev]')?page-1:button.matches('[data-ma-next]')?page+1:1});
        if(button.matches('[data-ma-remove]')) { selected.delete(button.dataset.maRemove);feedback();render();$('[data-ma-add]').focus(); }
        if(button.matches('[data-ma-document]')) {
            const row=catalog.get(button.dataset.maDocument);const facts=[['Dokumen',row.document],['Tipe',row.type],['Partner',row.partner_label||row.partner||'Belum terbukti'],['Tanggal',row.date],['Mata uang',row.currency],['Baris bank SAP',row.gl_key||'Belum terhubung'],['Melalui',row.parent_document||'Dokumen/jurnal sumber'],['Ketersediaan',row.unavailable||'Tersedia; diperiksa kembali saat disimpan']];
            $('[data-ma-facts]').innerHTML=facts.map(([k,v])=>`<dt>${esc(k)}</dt><dd>${esc(v)}</dd>`).join('');detail.showModal();
            const openSequence = ++detailSequence;
            renderRelations(row, row);
            if (row.type === 'JE' && ['customer', 'vendor'].includes(row.partner_type) && row.gl_key) {
                void loadJournalRelations(row, openSequence);
            }
        }
        if(button.matches('[data-ma-detail-close]')) detail.close();
    });
    function renderRelations(row, evidence) {
        const related = [...(evidence.invoice_links ?? [])];
        if (evidence.journal_url) related.push({label: 'JE ' + row.gl_key, url: evidence.journal_url});
        const term = document.createElement('dt');
        term.textContent = 'Relasi AR/AP';
        const entry = document.createElement('dd');
        for (const item of related) {
            const url = new URL(item.url, location.origin);
            if (url.origin !== location.origin || !['/workspace/ar', '/workspace/ap', '/workspace/bank'].includes(url.pathname)) continue;
            const link = document.createElement('a');
            link.className = 'control-link';
            link.href = url.href;
            link.textContent = item.label;
            if (entry.childNodes.length) entry.append(document.createTextNode(' · '));
            entry.append(link);
        }
        if (entry.childNodes.length) $('[data-ma-facts]').append(term, entry);
    }
    async function loadJournalRelations(row, openSequence) {
        const url = new URL(form.dataset.catalogUrl, location.origin);
        url.search = new URLSearchParams({
            account_id: form.dataset.account,
            snapshot_id: form.dataset.snapshot,
            bank_transaction_id: bankId,
            cutoff: form.dataset.cutoff,
            journal_document: row.id,
        }).toString();
        try {
            const response = await fetch(url, {
                credentials: 'same-origin', cache: 'no-store',
                headers: {Accept: 'application/json'}, signal: AbortSignal.timeout(20000),
            });
            if (!response.ok || response.status === 202) return;
            const evidence = await response.json();
            if (current() && detail.open && openSequence === detailSequence && evidence.source_revision === form.dataset.sourceRevision) {
                renderRelations(row, evidence);
            }
        } catch {
            // The detail remains available even when its related invoice lookup fails.
        }
    }
    $('[data-ma-query]').addEventListener('keydown', event => {if(event.key==='Enter'){event.preventDefault();$('[data-ma-search]').click();}});
    $('[data-ma-bank-query]').addEventListener('keydown', event => {if(event.key==='Enter'){event.preventDefault();$('[data-ma-bank-search]').click();}});
    form.addEventListener('bank:use-candidate', event => {
        bankId = form.dataset.bank;
        $('[data-ma-bank-label]').textContent = banks.get(bankId).label;
        if (disclosure && !disclosure.open) {
            disclosure.open = true;
            disclosure.querySelector('summary').focus();
        }
        void load(event.detail.groupCandidate ? {groupCandidate:event.detail.groupCandidate} : {query:event.detail.glKey,useGl:event.detail.glKey});
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        event.stopImmediatePropagation();
        const {error} = totals();
        if (submitting) return;
        if (error || !selected.size || loading) { feedback(error || 'Tambahkan minimal satu alokasi.');return; }

        submitting = true;
        feedback();
        const button = $('[data-ma-save]');
        const label = button.textContent;
        button.disabled = true;
        button.textContent = 'Menyimpan…';
        let navigating = false;
        const body = new FormData(form);
        const deadline = Date.now() + 180000;
        try {
            while (current()) {
                const response = await fetch(form.action, {
                    method: 'POST', body, credentials: 'same-origin', cache: 'no-store',
                    headers: {Accept: 'application/json'}, signal: AbortSignal.timeout(20000),
                });
                const data = await response.json().catch(() => null);
                if (response.status === 202 && data?.pending) {
                    if (Date.now() >= deadline) throw new Error('Bukti SAP masih disiapkan. Pilihan alokasi tetap ada.');
                    feedback(data.message, false);
                    await new Promise(resolve => setTimeout(resolve, 3000));
                    continue;
                }
                if (!response.ok || !data?.redirect) {
                    const fieldMessage = Object.values(data?.errors || {}).flat()[0];
                    throw new Error(fieldMessage || data?.message || 'Alokasi belum dapat disimpan. Pilihan alokasi tetap ada.');
                }
                const next = new URL(data.redirect, location.origin);
                if (next.origin !== location.origin) throw new Error('Tautan alokasi tidak valid.');
                navigating = true;
                location.assign(next);
                return;
            }
        } catch (error) {
            if (current()) feedback(error.name === 'TimeoutError' ? 'Respons menyimpan terlalu lama. Pilihan alokasi tetap ada.' : error.message);
        } finally {
            if (!navigating && current()) {
                submitting = false;
                button.textContent = label;
                update();
            }
        }
    });
    window.addEventListener('pagehide', () => { controller?.abort();bankRequest?.abort(); }, {once:true});
    render();
    $('[data-ma-choose-bank]').disabled = $('[data-ma-add]').disabled = false;
}
