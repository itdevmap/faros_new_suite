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
        attempts: 30, delay: 5000,
        current,
        read: async signal => {
            const response = await fetch(href, {method: 'GET', signal, credentials: 'same-origin', cache: 'no-store', headers: {'X-Requested-With': 'XMLHttpRequest'}});
            if (!response.ok || response.redirected) throw new Error('dashboard-read');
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
