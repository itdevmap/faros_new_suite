export function mountRuntimeProcesses(root) {
    const panel = root.querySelector('[data-runtime-processes]');
    if (!panel || panel.dataset.mounted) return;
    panel.dataset.mounted = 'true';
    const refresh = panel.querySelector('[data-runtime-refresh]');
    const feedback = panel.querySelector('[data-runtime-feedback]');
    const controller = new AbortController();
    let busy = false, timer;

    function render(result) {
        for (const row of panel.querySelectorAll('[data-runtime-row]')) {
            const data = result.processes?.[row.dataset.runtimeRow];
            if (!data) continue;
            const badge = row.querySelector('[data-runtime-state]');
            badge.textContent = data.label;
            badge.classList.toggle('yes', data.running);
            row.dataset.processState = data.state;
            for (const action of ['start', 'stop']) {
                row.querySelector(`[data-runtime-button="${action}"]`).disabled = !data[`can_${action}`];
            }
        }
        panel.querySelector('[data-runtime-checked]').textContent = 'Terakhir diperiksa: ' + result.checked_at;
    }

    async function request(form = null) {
        if (busy || !root.isConnected || (!form && document.hidden)) return;
        busy = true;
        clearTimeout(timer);
        panel.setAttribute('aria-busy', 'true');
        refresh.disabled = true;
        feedback.hidden = true;
        for (const button of panel.querySelectorAll('[data-runtime-button]')) button.disabled = true;
        let succeeded = false;
        try {
            const response = await fetch(form ? form.action : panel.dataset.statusUrl, {
                method: form ? 'POST' : 'GET', body: form ? new FormData(form) : undefined,
                headers: {Accept: 'application/json'}, credentials: 'same-origin', cache: 'no-store',
                signal: AbortSignal.any([controller.signal, AbortSignal.timeout(30000)]),
            });
            const data = response.headers.get('content-type')?.includes('application/json') ? await response.json() : {};
            if (!response.ok || response.redirected || !data.processes) {
                throw new Error([401, 403, 419].includes(response.status) || response.redirected
                    ? 'Sesi atau izin berubah. Muat ulang halaman sebelum melanjutkan.'
                    : (data.message || 'Status belum dapat diperiksa. Coba Periksa status.'));
            }
            render(data);
            succeeded = true;
            if (form) {
                feedback.textContent = form.dataset.runtimeAction === 'stop'
                    ? 'Penghentian diterima. Pekerjaan aktif diselesaikan dan antrean disimpan.'
                    : 'Status diperbarui. Tunggu konfirmasi proses aktif.';
                feedback.hidden = false;
            }
        } catch (error) {
            if (controller.signal.aborted) return;
            feedback.textContent = error.name === 'TimeoutError'
                ? 'Permintaan masih perlu diperiksa. Gunakan Periksa status sebelum mengulang tindakan.' : error.message;
            feedback.hidden = false;
        } finally {
            busy = false;
            refresh.disabled = false;
            panel.removeAttribute('aria-busy');
            // On errors leave mutations disabled until a fresh server status arrives.
            if (!succeeded) panel.dataset.processStatusStale = 'true';
            else delete panel.dataset.processStatusStale;
            if (root.isConnected) timer = setTimeout(() => request(), 5000);
        }
    }
    panel.addEventListener('submit', event => {
        const form = event.target.closest('[data-runtime-action]');
        if (!form) return;
        event.preventDefault();
        request(form);
    });
    refresh.addEventListener('click', () => request());
    document.addEventListener('visibilitychange', () => {
        if (!root.isConnected) { controller.abort(); clearTimeout(timer); return; }
        if (!document.hidden) request();
    }, {signal: controller.signal});
    const observer = new MutationObserver(() => {
        if (!root.isConnected) { controller.abort(); clearTimeout(timer); observer.disconnect(); }
    });
    observer.observe(document.body, {childList: true, subtree: true});
    timer = setTimeout(() => request(), 5000);
}
