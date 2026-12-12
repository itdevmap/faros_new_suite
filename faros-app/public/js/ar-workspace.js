/** Refresh published analysis and check unresolved DP references for the selected invoice. */
const starts = new Map();
const lookups = new Map();
const mountedLookups = new WeakSet();

async function requestDownPayment(form) {
    const abort = new AbortController();
    const timer = setTimeout(() => abort.abort(), 10000);
    try {
        const response = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: {Accept: 'application/json'},
            credentials: 'same-origin',
            cache: 'no-store',
            signal: abort.signal,
        });
        if (response.status === 401 || response.headers.get('X-Faros-Session-Expired') === '1') {
            document.dispatchEvent(new Event('faros:session-expired'));
            throw new Error('Sesi login berakhir. Silakan masuk kembali.');
        }
        if (!response.ok) {
            if (response.status === 504) throw new Error('SAP belum menjawab dalam waktu pencarian.');
            if (response.status === 422) throw new Error((await response.json()).message);
            if (response.status === 429) throw new Error('Terlalu banyak pencarian. Coba lagi sebentar.');
            throw new Error('Pencarian belum bisa dijalankan. Muat ulang halaman dan periksa akses.');
        }
        return await response.json();
    } catch (error) {
        if (abort.signal.aborted) throw new Error('SAP belum menjawab dalam 10 detik.');
        throw error;
    } finally {
        clearTimeout(timer);
    }
}

function cachedDownPayment(form) {
    const now = Date.now();
    for (const [url, entry] of lookups) {
        if (entry.expiresAt <= now) lookups.delete(url);
    }
    const previous = lookups.get(form.action);
    if (previous) return previous.request;

    // Share an in-flight read if the user returns to the same invoice during navigation.
    const entry = {expiresAt: now + 60000, request: requestDownPayment(form)};
    lookups.set(form.action, entry);
    entry.request.catch(() => { entry.expiresAt = Date.now() + 10000; });
    return entry.request;
}

async function lookupDownPayment(form) {
    if (!form.isConnected) return;
    const status = form.querySelector('[data-dp-lookup-status]');
    const results = form.querySelector('[data-dp-lookup-results]');
    status.hidden = false;
    status.textContent = 'Mencari dokumen dan jurnal DP di SAP…';
    try {
        const data = await cachedDownPayment(form);
        if (!form.isConnected) return;
        status.textContent = data.documents.length
            ? 'Ditemukan di SAP ' + data.documents.length + ' dari ' + data.requested + ' dokumen DP. Status matching mengikuti bukti snapshot.'
            : 'Dokumen DP belum ditemukan pada sumber SAP invoice ini.';
        for (const item of data.documents) {
            const row = document.createElement('li');
            const journal = item.journal ? 'Jurnal #' + item.journal : 'Jurnal DP belum ditemukan';
            row.textContent = [item.type + ' #' + item.number, item.date, item.active ? 'Aktif' : 'Status aktif belum terbukti', 'Total ' + item.total, 'Dibayar saat cek ' + item.paid, journal].join(' · ');
            results.append(row);
        }
        results.hidden = !data.documents.length;
    } catch (error) {
        if (form.isConnected) status.textContent = error.message || 'Pencarian DP belum berhasil.';
    }
}

export function mount(root) {
    for (const form of root.querySelectorAll('[data-dp-lookup]')) {
        if (mountedLookups.has(form)) continue;
        mountedLookups.add(form);
        setTimeout(() => lookupDownPayment(form), 200);
    }
    const pending = root.querySelector('[data-ar-analysis-pending]');
    if (!pending) return;
    const key = pending.dataset.arAnalysisPending;
    if (!starts.has(key)) starts.set(key, Date.now());
    const started = starts.get(key);
    const timer = setInterval(() => {
        if (!root.isConnected || Date.now() - started > 120000) { clearInterval(timer); return; }
        if (document.visibilityState !== 'visible' || root.querySelector('input:focus,textarea:focus,select:focus')) return;
        clearInterval(timer);
        const refresh = root.querySelector('[data-refresh-preview]');
        if (refresh) refresh.click();
    }, 10000);
}
