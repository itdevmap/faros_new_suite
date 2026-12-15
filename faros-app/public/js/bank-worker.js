export function mountBankWorker(root) {
    const panel = root.querySelector('[data-bank-worker]');
    if (!panel || panel.dataset.mounted) return;
    panel.dataset.mounted = 'true';
    const badge = panel.querySelector('[data-bank-worker-badge]');
    const message = panel.querySelector('[data-bank-worker-message]');
    const checked = panel.querySelector('[data-bank-worker-checked]');
    const feedback = panel.querySelector('[data-bank-worker-feedback]');
    const refresh = panel.querySelector('[data-bank-worker-refresh]');
    const form = panel.querySelector('[data-bank-worker-start]');
    const start = panel.querySelector('[data-bank-worker-start-button]');
    const lifetime = new AbortController();
    let timer, busy = false, attempts = 0, expires = Date.now() + 600000;
    const current = () => root.isConnected && panel.isConnected && document.querySelector('[data-bank-worker]') === panel;

    function show(data) {
        panel.dataset.state = data.state;
        badge.textContent = data.label;
        badge.classList.toggle('yes', data.running);
        message.textContent = data.message;
        checked.textContent = 'Terakhir diperiksa: ' + data.checked_at;
        if (start) {
            start.disabled = busy || !data.can_start;
            start.textContent = data.state === 'unmanaged' ? 'Aktifkan Penjaga' : 'Jalankan Proses';
        }
        feedback.hidden = true;
    }

    async function request(url, options = {}) {
        const controller = new AbortController();
        const abort = () => controller.abort();
        lifetime.signal.addEventListener('abort', abort, {once: true});
        const timeout = setTimeout(abort, 15000);
        try {
            const response = await fetch(url, {credentials: 'same-origin', cache: 'no-store', signal: controller.signal, ...options, headers: {Accept: 'application/json', ...options.headers}});
            if (!response.headers.get('content-type')?.includes('application/json')) throw new Error('Sesi atau sumber berubah. Muat ulang halaman untuk memeriksa status.');
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Status proses belum dapat diperiksa. Coba lagi.');
            if (panel.dataset.sourceRevision && data.source_revision !== panel.dataset.sourceRevision) throw new Error('Sumber berubah. Muat ulang halaman sebelum melanjutkan.');
            return data;
        } finally {
            clearTimeout(timeout);
            lifetime.signal.removeEventListener('abort', abort);
        }
    }

    function schedule(state) {
        clearTimeout(timer);
        if (Date.now() >= expires || attempts >= 30) return;
        timer = setTimeout(() => {
            if (!current()) { lifetime.abort(); return; }
            if (document.hidden) { schedule(state); return; }
            void inspect(false);
        }, state === 'starting' ? 2000 : 20000);
    }

    async function inspect(manual = true) {
        if (!current() || busy) return;
        if (manual) { attempts = 0; expires = Date.now() + 600000; }
        attempts++;
        busy = true;
        refresh.disabled = true;
        if (start) start.disabled = true;
        try {
            const data = await request(panel.dataset.statusUrl);
            if (!current()) return;
            busy = false;
            show(data);
            schedule(data.state);
        } catch (error) {
            if (current()) { feedback.textContent = error.name === 'AbortError' ? 'Pemeriksaan melewati batas waktu. Klik Periksa Status untuk mencoba lagi.' : error.message; feedback.hidden = false; }
        } finally { busy = false; refresh.disabled = false; }
    }

    form?.addEventListener('submit', async event => {
        event.preventDefault();
        if (!current() || busy || start.disabled) return;
        clearTimeout(timer);
        attempts = 0; expires = Date.now() + 600000;
        busy = true; start.disabled = true; refresh.disabled = true;
        message.textContent = 'Permintaan aktivasi sedang diproses…';
        feedback.hidden = true;
        try {
            const data = await request(form.action, {method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: new URLSearchParams(new FormData(form))});
            if (!current()) return;
            busy = false;
            show(data);
            schedule(data.state);
        } catch (error) {
            if (current()) { feedback.textContent = error.name === 'AbortError' ? 'Aktivasi belum terkonfirmasi. Klik Periksa Status sebelum mencoba lagi.' : error.message; feedback.hidden = false; }
        } finally { busy = false; refresh.disabled = false; }
    });
    refresh.addEventListener('click', () => { clearTimeout(timer); void inspect(); });
    window.addEventListener('pagehide', () => { clearTimeout(timer); lifetime.abort(); }, {once: true, signal: lifetime.signal});
    schedule(panel.dataset.state);
}
