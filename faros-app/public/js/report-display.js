import {createDisplayPoller} from './display-poller.js';

export function mountReportDisplay(root) {
const panel = root.querySelector('[data-report-display-pending]');
if (panel && !panel.dataset.polling) {
    panel.dataset.polling = '1';
    const href = location.href;
    const revision = document.querySelector('[data-global-source]')?.dataset.sourceRevision;
    const current = () => panel.isConnected && location.href === href && !document.querySelector('#premium-shell[aria-busy="true"]') && document.querySelector('[data-global-source]')?.dataset.sourceRevision === revision;
    const button = panel.querySelector('[data-report-display-retry]');
    const poller = createDisplayPoller({
        attempts: 120, delay: 5000,
        current,
        read: async signal => {
            const response = await fetch(href, {method: 'GET', signal, credentials: 'same-origin', cache: 'no-store', headers: {'X-Requested-With': 'XMLHttpRequest'}});
            if (!response.ok || response.redirected) throw new Error('report-read');
            const next = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (!current()) return false;
            if (!next.querySelector('[data-report-center]')) throw new Error('report-page');
            if (next.querySelector('[data-report-display-pending]')) return true;
            location.reload();
            return false;
        },
        failed: () => {
            panel.querySelector('[data-report-display-message]').textContent = 'Laporan belum selesai disiapkan. Periksa worker Rekonsiliasi di System atau coba muat ulang.';
            button.hidden = false;
        },
    });
    button.addEventListener('click', () => { button.hidden = true; poller.start(true); });
    poller.start();
}
}
