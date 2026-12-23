import {createDisplayPoller} from './display-poller.js';

export function mountDashboardDisplay(root) {
    const panel = root.querySelector('[data-dashboard-display-pending]');
    if (!panel || panel.dataset.polling) return;

    panel.dataset.polling = '1';
    const message = panel.querySelector('[data-dashboard-display-message]');
    const initialState = panel.dataset.dashboardDisplayState;
    const waitingStates = ['FAILED', 'WAITING_MEMORY'];
    const initialMessage = waitingStates.includes(initialState) ? 'Sedang menyiapkan ringkasan.' : message.textContent.trim();
    const href = location.href;
    const revision = document.querySelector('[data-global-source]')?.dataset.sourceRevision;
    const current = () => panel.isConnected && location.href === href && document.querySelector('[data-global-source]')?.dataset.sourceRevision === revision;
    const navigating = () => document.querySelector('#premium-shell[aria-busy="true"]');
    const refresh = () => {
        if (navigating() || root.querySelector('details[open] [data-dashboard-period-filter]')) return true;
        location.reload();
        return false;
    };
    let waiting = waitingStates.includes(initialState);
    const showState = (status) => {
        waiting = waitingStates.includes(status);
        const next = status === 'WAITING_MEMORY' ? 'FAROS akan memeriksa kembali ringkasan secara otomatis.'
            : (waiting ? 'Pembaruan tertunda. FAROS akan memeriksa kembali.' : initialMessage);
        if (message.textContent.trim() !== next) message.textContent = next;
    };

    createDisplayPoller({
        attempts: 240,
        delay: () => waiting ? 8000 : 2500,
        resumeImmediately: true,
        current,
        read: async signal => {
            if (navigating()) return true;
            const url = new URL(href);
            url.searchParams.set('display_status', '1');
            url.searchParams.set('summary_only', '1');
            let response;
            try {
                response = await fetch(url, {signal, credentials: 'same-origin', cache: 'no-store', redirect: 'manual', headers: {'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'}});
            } catch {
                if (current() && !document.hidden) showState('FAILED');
                return true;
            }
            if (!current()) return false;
            if (response.status === 423 || response.status === 429 || response.status >= 500) {
                showState('FAILED');
                return true;
            }
            if (!response.ok || response.redirected) {
                message.textContent = 'Ringkasan belum tersedia. Periksa sesi dan sumber yang dipilih.';
                return false;
            }
            if ((response.headers.get('content-type') || '').includes('application/json')) {
                const result = await response.json();
                if (!current()) return false;
                showState(result.status);
                if (result.status === 'FAILED') return true;
                if (result.status === 'READY' || (result.document_revision && result.document_revision !== panel.dataset.dashboardDocumentRevision)) return refresh();
                return ['PREPARING', 'REFRESHING', 'WAITING_MEMORY'].includes(result.status);
            }
            // Existing portfolio pages still return their authorized HTML.
            const next = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (!current()) return false;
            if (!next.querySelector('[data-live-dashboard], [data-v2-reconciliation]')) throw new Error('dashboard-page');
            const pending = next.querySelector('[data-dashboard-display-pending]');
            showState(pending?.dataset.dashboardDisplayState);
            return pending ? true : refresh();
        },
        failed: () => {
            message.textContent = 'Ringkasan belum dapat diperbarui.';
        },
    }).start();
}
