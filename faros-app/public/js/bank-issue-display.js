import { createDisplayPoller } from './display-poller.js?v=20261221-issues-resume';

export function mountBankIssueDisplay(root) {
    const panel = root.querySelector('[data-bank-issue-panel]');
    const pending = panel?.querySelector('[data-bank-issue-pending]');
    if (!pending || pending.dataset.polling) return;
    pending.dataset.polling = 'true';

    const revision = panel.dataset.sourceRevision;
    const locationKey = () => location.pathname + location.search;
    const pageKey = locationKey();
    const current = () => pending.isConnected && root.querySelector('[data-bank-issue-panel]') === panel
        && locationKey() === pageKey
        && (!revision || root.querySelector('[data-global-source]')?.dataset.sourceRevision === revision);
    const navigating = () => root.matches('[aria-busy="true"]');
    const message = pending.querySelector('[data-bank-issue-message]');
    let waiting = 0, failures = 0;

    function retry() {
        failures++;
        if (failures >= 3) message.textContent = 'Pemeriksaan tertunda. FAROS akan mencoba kembali otomatis.';
        return true;
    }

    createDisplayPoller({
        current,
        attempts: Infinity,
        resumeImmediately: true,
        delay: () => failures ? Math.min(30, 2 ** Math.min(failures, 5)) * 1000 : (waiting < 12 ? 2000 : 5000),
        failed: () => {
            message.textContent = 'Temuan belum dapat diperbarui. Periksa sesi atau muat ulang temuan.';
        },
        read: async signal => {
            if (navigating()) return true;
            let response;
            try {
                response = await fetch(pending.dataset.refreshUrl, {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { 'X-Faros-Bank-Issues': '1' },
                    signal,
                });
            } catch (error) {
                if (document.hidden || !current()) throw error;
                return retry();
            }
            if (!current()) return false;
            if (navigating()) return true;
            if ([423, 429, 500, 502, 503, 504].includes(response.status)) return retry();
            if (!response.ok || response.redirected) throw new Error('Temuan');
            if (response.status === 204) {
                if (failures >= 3) message.textContent = 'Bukti SAP sedang diperiksa. Temuan akan tampil otomatis.';
                failures = 0;
                waiting++;
                return true;
            }
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (!current()) return false;
            if (navigating()) return true;
            const next = page.querySelector('[data-bank-issue-panel]');
            if (!next || next.dataset.sourceRevision !== revision) throw new Error('Sumber Temuan');
            const result = next.querySelector(':scope > [data-bank-issue-result]');
            if (!result) throw new Error('Hasil Temuan');
            // Keep the original filters and any unsubmitted edits while the evidence is prepared.
            pending.replaceWith(result);
            return false;
        },
    }).start();
}
