export function mountBankWorkbench(root) {
    const page = root.querySelector('[data-bank-workbench]');
    if (!page || page.dataset.mounted) return;
    page.dataset.mounted = 'true';
    const automatic = page.dataset.autoEnabled === '1' && !page.dataset.searchTransaction;
    const searchRun = page.dataset.searchRun;
    const candidateOnly = !!page.dataset.searchTransaction || (page.dataset.autoEnabled !== '1' && page.dataset.candidateEnabled === '1');
    if (!automatic && !candidateOnly && !searchRun) return;
    const panel = page.querySelector('[data-auto-progress]');
    const message = page.querySelector('[data-auto-message]');
    const retry = page.querySelector('[data-auto-retry]');
    const revision = page.dataset.sourceRevision;
    let timer, stopped = false, active = false, polling = false;
    let statusUrl, statusWaitOnly = false, retryMode = 'start', retryExplicit = false;
    const lifetime = new AbortController();
    const current = () => !stopped && root.isConnected && page.isConnected && document.querySelector('[data-bank-workbench]') === page;
    const observer = new MutationObserver(() => { if (!current()) dispose(); });
    observer.observe(document.documentElement, {subtree: true, childList: true});
    function dispose() {
        stopped = true; clearTimeout(timer); lifetime.abort(); observer.disconnect();
        window.removeEventListener('pagehide', dispose);
    }
    function show(text, error = false) {
        if (!current()) return;
        panel.hidden = false;
        panel.classList.toggle('error', error);
        message.textContent = text;
        retry.hidden = !error;
        panel.querySelector('.premium-spinner').hidden = error;
    }
    async function request(url, options = {}) {
        const controller = new AbortController();
        const cancel = () => controller.abort();
        lifetime.signal.addEventListener('abort', cancel, {once: true});
        let timedOut = false;
        const timeout = setTimeout(() => { timedOut = true; controller.abort(); }, 25000);
        try {
            const response = await fetch(url, {credentials: 'same-origin', cache: 'no-store', signal: controller.signal, ...options});
            if ([401, 419].includes(response.status) || response.redirected || !response.headers.get('content-type')?.includes('application/json')) {
                throw Object.assign(new Error('Sesi atau sumber berubah. Muat ulang halaman untuk melanjutkan.'), {reload: true});
            }
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Proses otomatis belum dapat dilanjutkan. Periksa sumber dan hak akses.');
            if (revision && data.source_revision !== revision) throw Object.assign(new Error('Sumber berubah. Muat ulang halaman sebelum melanjutkan.'), {reload: true});
            return data;
        } catch (error) {
            if (timedOut || error.name === 'AbortError' || error.name === 'TimeoutError') {
                throw Object.assign(new Error(options.method === 'POST'
                    ? 'Permintaan belum terkonfirmasi. Klik Coba lagi untuk memeriksa proses yang sama.'
                    : 'Pemeriksaan status terlalu lama. Proses matching dapat tetap berjalan; klik Coba lagi.'), {unconfirmed: options.method === 'POST'});
            }
            if (error instanceof TypeError) throw Object.assign(new Error('Koneksi terputus. Klik Coba lagi untuk melanjutkan pemeriksaan.'), {unconfirmed: options.method === 'POST'});
            throw error;
        } finally {
            clearTimeout(timeout);
            lifetime.signal.removeEventListener('abort', cancel);
        }
    }
    async function poll(url, waitOnly = false) {
        if (!current() || polling) return;
        clearTimeout(timer);
        statusUrl = url; statusWaitOnly = waitOnly;
        polling = true;
        try {
            const data = await request(url, {headers: {Accept: 'application/json'}});
            if (!current()) return;
            const automation = data.automation?.status || 'disabled';
            if (data.status === 'failed') { retryMode = automatic || candidateOnly ? 'start' : 'reload'; retryExplicit = true; show(data.error_message || 'Pencarian gagal. Periksa bukti sebelum mencoba lagi.', true); return; }
            if (data.status === 'queued' && ['paused', 'stopping', 'unresponsive', 'unavailable'].includes(data.worker_state)) {
                retryMode = 'status';
                const messages = {
                    paused: 'Worker matching dinonaktifkan. Aktifkan melalui Koneksi SAP & Sync, lalu periksa lagi. Permintaan tetap tersimpan.',
                    stopping: 'Worker sedang dihentikan. Tunggu sampai selesai, aktifkan kembali, lalu periksa lagi. Permintaan tetap tersimpan.',
                    unresponsive: 'Worker tidak merespons. Minta administrator memeriksa proses, lalu periksa lagi. Permintaan tetap tersimpan.',
                    unavailable: 'Worker matching belum siap. Periksa konfigurasi antrean, lalu periksa lagi. Permintaan tetap tersimpan.',
                };
                show(messages[data.worker_state], true);
                return;
            }
            if (data.status === 'completed' && waitOnly && !['queued', 'preparing_review', 'approving'].includes(automation)) { dispose(); root.querySelector('[data-refresh-preview]')?.click(); return; }
            if (automation === 'blocked') { retryMode = 'start'; retryExplicit = true; show('Persiapan review otomatis tertahan. Bukti, izin, hold, atau kebijakan perlu diperiksa.', true); return; }
            if (data.status === 'completed' && ['completed', 'not_requested', 'disabled'].includes(automation)) {
                show('Pemeriksaan sistem selesai. Memuat status terbaru…');
                dispose();
                root.querySelector('[data-refresh-preview]')?.click();
                return;
            }
            show(data.status === 'queued'
                ? (data.worker_state === 'unavailable' ? 'Worker matching belum siap. Sistem mencoba mengaktifkannya kembali…' : 'Matching mengantre. Menunggu worker pencocokan bank…')
                : data.status === 'completed' ? 'Pencocokan selesai. Memuat hasil alokasi…'
                : data.total === null ? 'Menyiapkan data SAP untuk pencocokan…'
                : `Sistem mencari pasangan SAP: ${data.processed}/${data.total} transaksi.`);
            timer = setTimeout(() => poll(url, waitOnly), 3000);
        } catch (error) {
            if (current()) { retryMode = error.reload ? 'reload' : 'status'; show(error.message || 'Status otomatis belum dapat dibaca. Coba lagi.', true); }
        } finally { polling = false; }
    }
    async function start(explicitRetry = false) {
        if (!current() || active) return;
        active = true;
        show(candidateOnly ? 'Sistem membaca pihak pada mutasi dan mencari pasangan SAP sesuai sumber serta cut-off…' : 'Sistem mencari pasangan dan menghitung alokasi terverifikasi…');
        const body = new URLSearchParams({_token: document.querySelector('meta[name=csrf-token]').content, _source_revision: revision, bank_account_id: page.dataset.account, sap_snapshot_id: page.dataset.snapshot, cutoff: page.dataset.cutoff, retry: explicitRetry ? '1' : '0'});
        body.set('run_requested', '1');
        if (page.dataset.searchTransaction) body.set('bank_transaction_id', page.dataset.searchTransaction);
        if (candidateOnly) body.set('automatic_candidate', '1');
        try {
            const data = await request(candidateOnly ? page.dataset.candidateUrl : page.dataset.autoUrl, {method: 'POST', headers: {Accept: 'application/json', 'Content-Type': 'application/x-www-form-urlencoded'}, body});
            if (current()) await poll(data.status_url, data.wait_only === true);
        } catch (error) {
            if (current()) { retryMode = error.reload ? 'reload' : 'start'; retryExplicit = error.unconfirmed ? false : explicitRetry; show(error.message || 'Otomatisasi belum dapat dijalankan.', true); }
        }
        finally { active = false; }
    }
    retry.addEventListener('click', () => {
        if (!current() || active || polling) return;
        clearTimeout(timer);
        if (retryMode === 'reload') { location.reload(); return; }
        if (retryMode === 'status' && statusUrl) {
            show('Memeriksa kembali status pencocokan…');
            void poll(statusUrl, statusWaitOnly);
        } else void start(retryExplicit);
    });
    if (candidateOnly && ['queued','running'].includes(page.dataset.candidateRunState) && page.dataset.autoRun) void poll(page.dataset.autoRun, true);
    else if (!candidateOnly && ['queued', 'preparing_review', 'approving'].includes(page.dataset.autoState) && page.dataset.autoRun) void poll(page.dataset.autoRun);
    else if (!candidateOnly && page.dataset.autoState === 'blocked') { retryExplicit = true; show('Approval otomatis tertahan. Periksa bukti, izin, hold, atau kebijakan sebelum mencoba lagi.', true); }
    else if (searchRun) void poll(searchRun, true);
    window.addEventListener('pagehide', dispose, {once: true});
}
