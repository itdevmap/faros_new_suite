import {createDisplayPoller} from './display-poller.js';

export function mountDashboardDisplay(root) {
const panel = root.querySelector('[data-dashboard-display-pending]');
if (panel && !panel.dataset.polling) {
    panel.dataset.polling = '1';
    const href = location.href;
    const revision = document.querySelector('[data-global-source]')?.dataset.sourceRevision;
    const current = () => panel.isConnected && location.href === href && !document.querySelector('#premium-shell[aria-busy="true"]') && document.querySelector('[data-global-source]')?.dataset.sourceRevision === revision;
    const button = panel.querySelector('[data-dashboard-display-retry]');
    const poller = createDisplayPoller({
        // The existing worker has a 480-second preparation budget. Keep a
        // bounded visible-page wait long enough to observe its result.
        attempts: 120, delay: 5000,
        current,
        read: async signal => {
            const url = new URL(href); url.searchParams.set('display_status', '1');
            const response = await fetch(url, {method: 'GET', signal, credentials: 'same-origin', cache: 'no-store', headers: {'X-Requested-With': 'XMLHttpRequest', Accept:'application/json'}});
            if (!response.ok || response.redirected) throw new Error('dashboard-read');
            if ((response.headers.get('content-type') || '').includes('application/json')) {
                const result = await response.json();
                if (!current()) return false;
                if (result.document_revision && result.document_revision !== panel.dataset.dashboardDocumentRevision) { location.reload(); return false; }
                if (result.status === 'PREPARING' || result.status === 'REFRESHING') {
                    // A verified bank result can arrive before the full report.
                    if (result.bank_revision && result.bank_revision !== panel.dataset.dashboardBankRevision) { location.reload(); return false; }
                    return true;
                }
                if (result.status !== 'READY') throw new Error('dashboard-preparation');
                // Keep watching a deferred bank component even though AR/AP and
                // the enclosing display are ready. Reload once progress changes.
                if (result.bank_pending && result.bank_revision === panel.dataset.dashboardBankRevision) return true;
                location.reload(); return false;
            }
            // Existing portfolio pages still return their authorized HTML.
            const next = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (!current()) return false;
            if (!next.querySelector('[data-live-dashboard], [data-v2-reconciliation]')) throw new Error('dashboard-page');
            if (next.querySelector('[data-dashboard-display-pending]')) return true;
            location.reload();
            return false;
        },
        failed: () => {
            panel.querySelector('[data-dashboard-display-message]').textContent = 'Ringkasan belum siap diperbarui. Periksa status worker atau coba muat ulang.';
            button.hidden = false;
        },
    });
    button.addEventListener('click', () => { button.hidden = true; poller.start(true); });
    poller.start();
}
}
