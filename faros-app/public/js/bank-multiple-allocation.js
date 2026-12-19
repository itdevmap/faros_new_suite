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
    const catalog = new Map(), selected = new Map(), visible = new Set();
    const picker = $('[data-ma-picker]'), detail = $('[data-ma-detail]');
    let bankRemaining = rawMoney(form.dataset.bankRemaining), page = 1, totalPages = 1, loading = false, loadFailed = false, submitting = false, requestId = 0, controller;
    let catalogRequested = false;
    const current = () => root.isConnected && document.querySelector('[data-bank-document-allocation]') === form;
    const currency = form.dataset.currency === 'IDR' ? 'Rp ' : form.dataset.currency + ' ';
    function feedback(text = '', error = true) {
        $('[data-ma-error]').textContent = text;
        $('[data-ma-error]').hidden = !text;
        $('[data-ma-error]').classList.toggle('error', error);
    }
    function conflict(row) {
        return [...selected.keys()].some(id => {
            const other = catalog.get(id);
            return other.gl_key === row.gl_key && other.role !== row.role;
        });
    }
    function totals() {
        let total = 0n, error = '', groups = new Map();
        for (const [id, input] of selected) {
            const row = catalog.get(id), value = inputMoney(input), cap = rawMoney(row.remaining);
            if (value === null || value <= 0n || cap === null || value > cap || row.unavailable) error = 'Alokasi harus positif dan tidak melebihi nilai sumber yang tersedia. Gunakan format 1.200.000,25.';
            if (value === null) continue;
            total += value;
            groups.set(row.gl_key, (groups.get(row.gl_key) || 0n) + value);
            if (conflict(row)) error = 'Pilih rincian invoice atau payment/jurnal induknya; keduanya mewakili kas yang sama.';
            if (groups.get(row.gl_key) > rawMoney(row.gl_remaining)) error = 'Gabungan alokasi melebihi kapasitas baris bank SAP yang sama.';
        }
        if (bankRemaining === null) error = 'Kapasitas mutasi belum tersedia. Muat ulang bukti.';
        else if (total > bankRemaining) error = 'Total alokasi melebihi sisa mutasi bank. Kurangi nominal alokasi.';
        return {total, error, remaining: bankRemaining === null ? null : bankRemaining - total};
    }
    function update() {
        const {total, error, remaining} = totals();
        $('[data-ma-total]').textContent = currency + formatMoney(total);
        $('[data-ma-remaining]').textContent = remaining === null ? 'Belum tersedia' : currency + formatMoney(remaining);
        $('[data-ma-note]').textContent = error || (remaining === 0n && selected.size ? 'Selisih nol. Simpan draft untuk pemeriksaan sumber dan approval FAROS; bukan perintah posting atau pelunasan SAP.' : `Terdapat selisih ${remaining === null ? 'yang belum diketahui' : currency + formatMoney(remaining)}. Anda dapat menambahkan dokumen lain atau menyesuaikan alokasi, lalu mengajukan review.`);
        $('.ma-remaining').classList.toggle('invalid', !!error);
        $('[data-ma-save]').disabled = loading || loadFailed || submitting || !!error || !selected.size;
        const inputs = $('[data-ma-inputs]'); inputs.replaceChildren();
        [...selected].forEach(([id, input], index) => {
            const value = inputMoney(input);
            if (value === null) return;
            for (const [key, text] of [['document_id', id], ['amount', plain(value)]]) {
                const field = document.createElement('input');field.type = 'hidden';field.name = `document_allocations[${index}][${key}]`;field.value = text;inputs.append(field);
            }
        });
        const checks = [...$('[data-ma-rows]').querySelectorAll('[data-ma-check]:not(:disabled)')];
        $('[data-ma-all]').disabled = loading || !checks.length;
        $('[data-ma-all]').checked = !!checks.length && checks.every(c => c.checked);
        $('[data-ma-all]').indeterminate = checks.some(c => c.checked) && !checks.every(c => c.checked);
    }
    function check(row) {
        return `<input type="checkbox" data-ma-check="${esc(row.id)}" aria-label="Alokasikan ${esc(row.document)}" ${selected.has(row.id) ? 'checked' : ''} ${row.unavailable || conflict(row) || loading ? 'disabled' : ''}>`;
    }
    function render() {
        const ids = [...new Set([...selected.keys(), ...visible])];
        $('[data-ma-rows]').innerHTML = ids.length ? ids.map(id => {
            const row = catalog.get(id), chosen = selected.has(id);
            return `<tr class="${chosen ? 'ma-selected' : ''}"><td>${check(row)}</td><td><button type="button" class="ma-doc-link" data-ma-document="${esc(id)}">${esc(row.document)} ↗</button>${row.parent_document ? `<small>Melalui ${esc(row.parent_document)}</small>` : ''}${row.unavailable ? `<small class="ma-unavailable">${esc(row.unavailable)}</small>` : ''}</td><td>${esc(row.type)}</td><td>${esc(row.partner_label || row.partner || '—')}</td><td class="ma-number">${rawMoney(row.amount) === null ? 'Belum tersedia' : formatMoney(rawMoney(row.amount))}</td><td><label class="ma-amount"><input type="text" inputmode="decimal" data-ma-amount="${esc(id)}" aria-label="Alokasi ${esc(row.document)}" value="${esc(selected.get(id) ?? '')}" placeholder="0" ${chosen ? '' : 'disabled'} autocomplete="off"><span aria-hidden="true">✎</span></label></td><td><button type="button" class="ma-remove" data-ma-remove="${esc(id)}" aria-label="Hapus ${esc(row.document)}">×</button></td></tr>`;
        }).join('') : `<tr><td colspan="7" class="ops-empty">${loading ? 'Memuat dokumen…' : 'Belum ada dokumen untuk dipilih. Klik + Tambah Alokasi untuk mencari pada sumber yang sama.'}</td></tr>`;
        section.querySelectorAll('[data-ma-picker-rows] [data-ma-check]').forEach(c => { const row = catalog.get(c.dataset.maCheck);c.checked = selected.has(row.id);c.disabled = !!row.unavailable || conflict(row) || loading; });
        update();
    }
    function toggle(id, value) {
        const row = catalog.get(id);
        if (!row || row.unavailable || conflict(row) || submitting) return;
        if (!value) selected.delete(id);
        else {
            if (selected.size >= 100) { feedback('Maksimal 100 dokumen per draft.'); return; }
            const t = totals();
            const inGroup = [...selected].reduce((sum, [otherId, input]) => catalog.get(otherId).gl_key === row.gl_key ? sum + (inputMoney(input) ?? 0n) : sum, 0n);
            const cap = [rawMoney(row.remaining), (rawMoney(row.gl_remaining) ?? 0n) - inGroup, t.remaining ?? 0n].reduce((a, b) => a === null || b < a ? b : a, null);
            if (cap === null || cap <= 0n) { feedback('Sisa mutasi atau kapasitas dokumen sudah habis. Sesuaikan alokasi terlebih dahulu.'); return; }
            selected.set(id, formatMoney(cap)); visible.add(id);
        }
        feedback(); render();
        (picker.open ? picker : form).querySelector(`[data-ma-check="${id}"]`)?.focus({preventScroll:true});
    }
    async function load({query = '', type = '', targetPage = 1, initial = false, useGl = null} = {}) {
        controller?.abort(); controller = new AbortController();const own = ++requestId;
        loading = true;feedback();$('[data-ma-loading]').hidden = false;$('[data-ma-retry]').hidden = true;form.setAttribute('aria-busy', 'true');render();
        const privateSearch = !!query;
        const url = new URL(privateSearch ? form.dataset.searchUrl : form.dataset.catalogUrl, location.origin);
        const parameters = new URLSearchParams({account_id:form.dataset.account,snapshot_id:form.dataset.snapshot,bank_transaction_id:form.dataset.bank,cutoff:form.dataset.cutoff,type,page:String(targetPage)});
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
            feedback();
            loadFailed = false;
            bankRemaining = rawMoney(data.bank_remaining);page = data.page;totalPages = Math.max(1, Math.ceil(data.total / data.per_page));
            data.rows.forEach(row => catalog.set(row.id, row));
            if (initial) data.rows.filter(row => !row.unavailable).slice(0, 5).forEach(row => visible.add(row.id));
            $('[data-ma-picker-rows]').innerHTML = data.rows.length ? data.rows.map(row => `<tr><td>${check(row)}</td><td><button type="button" class="ma-doc-link" data-ma-document="${esc(row.id)}">${esc(row.document)} ↗</button><small>${esc(row.date)}</small></td><td>${esc(row.type)}<small>${esc(row.partner_label || row.partner || '—')}</small></td><td class="ma-number">${rawMoney(row.amount) === null ? 'Belum tersedia' : formatMoney(rawMoney(row.amount))}</td><td>${esc(row.unavailable || (row.parent_document ? 'Melalui '+row.parent_document : 'Baris bank '+row.gl_key))}</td></tr>`).join('') : '<tr><td colspan="5" class="ops-empty">Tidak ada dokumen dalam filter ini.</td></tr>';
            $('[data-ma-page]').textContent = `Halaman ${page}/${totalPages} · ${data.total} dokumen`;
            $('[data-ma-prev]').disabled = page <= 1;$('[data-ma-next]').disabled = page >= totalPages;
            if (useGl) { const row = data.rows.find(row => row.gl_key === useGl && row.role === 'parent' && !row.unavailable);if(row){visible.add(row.id);toggle(row.id,true);}else{feedback('Kandidat tidak mempunyai dokumen/baris bank yang tersedia untuk alokasi ini.');} }
        } catch (error) {
            if (own === requestId && current()) { loadFailed = true;feedback(['AbortError','TimeoutError'].includes(error.name) ? 'Permintaan dokumen terlalu lama. Coba lagi; pilihan alokasi tetap tersimpan.' : error instanceof SyntaxError ? 'Respons atau sesi berubah. Muat ulang halaman dan masuk kembali bila diperlukan.' : error instanceof TypeError ? 'Koneksi dokumen terputus. Periksa koneksi lalu coba lagi.' : error.message);$('[data-ma-retry]').hidden = false; }
        } finally {
            if (own === requestId && current()) { loading = false;$('[data-ma-loading]').hidden = true;form.removeAttribute('aria-busy');render(); }
        }
    }
    section.addEventListener('change', event => {
        if (event.target.matches('[data-ma-check]')) toggle(event.target.dataset.maCheck, event.target.checked);
        if (event.target.matches('[data-ma-all]')) { const value = event.target.checked;[...visible].forEach(id => {if(selected.has(id) !== value)toggle(id,value);}); }
    });
    section.addEventListener('input', event => { if(event.target.matches('[data-ma-amount]')) { selected.set(event.target.dataset.maAmount,event.target.value);update(); } });
    section.addEventListener('click', event => {
        const button = event.target.closest('button');if(!button)return;
        if(button.matches('[data-ma-add]')) { picker.showModal();$('[data-ma-query]').focus();void load(); }
        if(button.matches('[data-ma-close]')) { picker.close();$('[data-ma-add]').focus(); }
        if(button.matches('[data-ma-retry]')) void load({initial:!visible.size});
        if(button.matches('[data-ma-search],[data-ma-prev],[data-ma-next]')) void load({query:$('[data-ma-query]').value.trim(),type:$('[data-ma-type]').value,targetPage:button.matches('[data-ma-prev]')?page-1:button.matches('[data-ma-next]')?page+1:1});
        if(button.matches('[data-ma-remove]')) { selected.delete(button.dataset.maRemove);visible.delete(button.dataset.maRemove);feedback();render();$('[data-ma-add]').focus(); }
        if(button.matches('[data-ma-document]')) {
            const row=catalog.get(button.dataset.maDocument);const facts=[['Dokumen',row.document],['Tipe',row.type],['Partner',row.partner_label||row.partner||'Belum terbukti'],['Tanggal',row.date],['Mata uang',row.currency],['Baris bank SAP',row.gl_key||'Belum terhubung'],['Melalui',row.parent_document||'Dokumen/jurnal sumber'],['Ketersediaan',row.unavailable||'Tersedia; diperiksa kembali saat disimpan']];
            $('[data-ma-facts]').innerHTML=facts.map(([k,v])=>`<dt>${esc(k)}</dt><dd>${esc(v)}</dd>`).join('');detail.showModal();
            if(row.ar_url){const url=new URL(row.ar_url,location.origin);if(url.origin===location.origin&&url.pathname==='/workspace/ar'){const link=document.createElement('a');link.className='control-link';link.href=url.href;link.textContent='Lihat invoice/payment dan status alokasi AR';const entry=document.createElement('dd');entry.append(link);$('[data-ma-facts]').append(entry);}}
            if(row.ap_url){const url=new URL(row.ap_url,location.origin);if(url.origin===location.origin&&url.pathname==='/workspace/ap'){const link=document.createElement('a');link.className='control-link';link.href=url.href;link.textContent='Lihat invoice/payment dan status alokasi AP';const entry=document.createElement('dd');entry.append(link);$('[data-ma-facts]').append(entry);}}
        }
        if(button.matches('[data-ma-detail-close]')) detail.close();
    });
    $('[data-ma-query]').addEventListener('keydown', event => {if(event.key==='Enter'){event.preventDefault();$('[data-ma-search]').click();}});
    form.addEventListener('reset', () => {selected.clear();feedback();queueMicrotask(render);});
    form.addEventListener('bank:use-candidate', event => {
        catalogRequested = true;
        if (disclosure && !disclosure.open) {
            disclosure.open = true;
            disclosure.querySelector('summary').focus();
        }
        void load({query:event.detail.glKey,useGl:event.detail.glKey});
    });
    form.addEventListener('submit', event => {
        const {error}=totals();
        if(error||!selected.size||loading||loadFailed||submitting){event.preventDefault();event.stopImmediatePropagation();feedback(error||'Centang minimal satu dokumen dan tunggu pemeriksaan selesai.');return;}
        // Shared faros.js owns pending/disabled state after this event bubbles.
        submitting=true;
    });
    window.addEventListener('pagehide',()=>controller?.abort(),{once:true});
    function loadInitialCatalog() {
        if (catalogRequested || (disclosure && !disclosure.open) || !current()) return;
        catalogRequested = true;
        void load({initial:true});
    }
    disclosure?.addEventListener('toggle', loadInitialCatalog);
    render();
    loadInitialCatalog();
}
