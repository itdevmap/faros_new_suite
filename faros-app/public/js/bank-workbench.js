export function mountBankWorkbench(root) {
    const page = root.querySelector('[data-bank-workbench]');
    if (!page || page.dataset.mounted) return;
    page.dataset.mounted = 'true';
    const automatic = page.dataset.autoEnabled === '1';
    const searchRun = page.dataset.searchRun;
    const candidateOnly = page.dataset.autoEnabled !== '1' && page.dataset.candidateEnabled === '1';
    if (!automatic && !candidateOnly && !searchRun) return;
    const panel = page.querySelector('[data-auto-progress]');
    const message = page.querySelector('[data-auto-message]');
    const retry = page.querySelector('[data-auto-retry]');
    const revision = page.dataset.sourceRevision;
    let timer, stopped = false, active = false;
    const controller = new AbortController();
    const current = () => !stopped && root.isConnected && document.querySelector('[data-bank-workbench]') === page;
    function show(text, error = false) {
        if (!current()) return;
        panel.hidden = false;
        panel.classList.toggle('error', error);
        message.textContent = text;
        retry.hidden = !error;
        panel.querySelector('.premium-spinner').hidden = error;
    }
    async function request(url, options = {}) {
        const timeout = setTimeout(() => controller.abort(), 25000);
        try {
            const response = await fetch(url, {credentials: 'same-origin', cache: 'no-store', signal: controller.signal, ...options});
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Proses otomatis belum dapat dilanjutkan. Periksa sumber dan hak akses.');
            if (revision && data.source_revision !== revision) throw new Error('Sumber berubah. Muat ulang halaman sebelum melanjutkan.');
            return data;
        } finally { clearTimeout(timeout); }
    }
    async function poll(url, waitOnly = false) {
        if (!current()) return;
        try {
            const data = await request(url, {headers: {Accept: 'application/json'}});
            if (!current()) return;
            if (data.status === 'failed') { show(data.error_message || 'Pencarian gagal. Periksa bukti sebelum mencoba lagi.', true); return; }
            if (data.status === 'completed' && waitOnly && !['queued', 'preparing_review', 'approving'].includes(data.automation.status)) { stopped = true; root.querySelector('[data-refresh-preview]')?.click(); return; }
            if (data.automation.status === 'blocked') { show('Persiapan review otomatis tertahan. Bukti, izin, hold, atau kebijakan perlu diperiksa.', true); return; }
            if (data.status === 'completed' && data.automation.status === 'completed') {
                show('Pemeriksaan sistem selesai. Memuat status terbaru…');
                stopped = true;
                root.querySelector('[data-refresh-preview]')?.click();
                return;
            }
            show(data.status === 'completed' ? 'Kecocokan selesai. Menyiapkan hasil untuk review FAROS…' : `Sistem mencari pasangan SAP: ${data.processed}/${data.total || '…'} transaksi.`);
            timer = setTimeout(() => poll(url, waitOnly), 3000);
        } catch (error) { if (current()) show(error.message || 'Status otomatis belum dapat dibaca. Coba lagi.', true); }
    }
    async function start(explicitRetry = false) {
        if (!current() || active) return;
        active = true;
        show(candidateOnly ? 'Sistem membaca pihak pada mutasi dan mencari pasangan SAP sesuai sumber serta cut-off…' : 'Sistem menyiapkan pencocokan dan approval untuk pasangan exact yang terverifikasi…');
        const body = new URLSearchParams({_token: document.querySelector('meta[name=csrf-token]').content, _source_revision: revision, bank_account_id: page.dataset.account, sap_snapshot_id: page.dataset.snapshot, cutoff: page.dataset.cutoff, retry: explicitRetry ? '1' : '0'});
        if (candidateOnly) body.set('automatic_candidate', '1');
        try {
            const data = await request(candidateOnly ? page.dataset.candidateUrl : page.dataset.autoUrl, {method: 'POST', headers: {Accept: 'application/json', 'Content-Type': 'application/x-www-form-urlencoded'}, body});
            if (current()) await poll(data.status_url, data.wait_only === true);
        } catch (error) { if (current()) show(error.message || 'Otomatisasi belum dapat dijalankan.', true); }
        finally { active = false; }
    }
    retry.addEventListener('click', () => { clearTimeout(timer); if (controller.signal.aborted) { location.reload(); return; } void start(true); });
    if (candidateOnly && page.dataset.candidateNeedRequest === '1') void start();
    else if (candidateOnly && ['queued','running'].includes(page.dataset.candidateRunState) && page.dataset.autoRun) void poll(page.dataset.autoRun, true);
    else if (!candidateOnly && page.dataset.autoNeedRequest === '1') void start();
    else if (!candidateOnly && ['queued', 'preparing_review', 'approving'].includes(page.dataset.autoState) && page.dataset.autoRun) void poll(page.dataset.autoRun);
    else if (!candidateOnly && page.dataset.autoState === 'blocked') show('Approval otomatis tertahan. Periksa bukti, izin, hold, atau kebijakan sebelum mencoba lagi.', true);
    window.addEventListener('pagehide', () => { stopped = true; clearTimeout(timer); controller.abort(); }, {once: true});
}
