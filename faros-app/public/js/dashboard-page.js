import { createDisplayPoller } from './display-poller.js?v=20261219-bank-live';

function mountBankDifference(card) {
    const value = card.querySelector('.v3-kpi-copy strong');
    const note = card.querySelector('.v3-kpi-copy p');
    const badge = card.querySelector('.v3-badge');
    const revision = document.querySelector('[data-global-source]')?.dataset.sourceRevision;
    const current = () => card.isConnected && document.querySelector('[data-global-source]')?.dataset.sourceRevision === revision;
    const navigating = () => document.querySelector('#premium-shell[aria-busy="true"]');
    const setText = (element, text) => { if (element.textContent !== text) element.textContent = text; };
    let pending = card.dataset.bankDifferencePending === '1';
    let failedRead = false;

    createDisplayPoller({
        current,
        attempts: Infinity,
        delay: () => pending && !failedRead ? 5000 : 20000,
        read: async signal => {
            if (navigating()) return true;
            try {
                const response = await fetch(card.dataset.bankDifferenceUrl, {
                    signal, credentials: 'same-origin', cache: 'no-store', redirect: 'manual',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!current()) return false;
                if (navigating()) return true;
                if (response.type === 'opaqueredirect' || [401, 403, 409, 422].includes(response.status)) {
                    setText(value, 'Belum tersedia');
                    setText(note, response.status === 422
                        ? 'Bukti Bank Difference belum dapat diperiksa untuk filter ini.'
                        : 'Periksa sesi dan pilihan sumber global.');
                    setText(badge, 'FAROS');
                    return false;
                }
                if (!response.ok || !response.headers.get('Content-Type')?.includes('application/json')) {
                    failedRead = true;
                    return true;
                }
                const result = await response.json();
                if (!current()) return false;
                if (navigating()) return true;
                const detail = new URL(result.detail_url, location.href);
                if (detail.origin === location.origin && card.href !== detail.href) card.href = detail.href;
                setText(value, result.value);
                setText(note, result.note);
                setText(badge, result.badge);
                pending = result.pending;
                failedRead = false;
            } catch {
                if (!document.hidden) failedRead = true;
            }
            return true;
        },
    }).start();
}

export function mount(root) {
    root.querySelector('[data-dashboard-period-open]')?.addEventListener('click', () => {
        const panel = root.querySelector('#dashboard-period-details');
        if (!panel) return;

        panel.open = true;
        panel.scrollIntoView({ block: 'center', behavior: 'smooth' });
        panel.querySelector('input[name=cutoff]')?.focus({ preventScroll: true });
    });

    const dashboard = root.querySelector('[data-live-dashboard]');
    const bank = dashboard.querySelector('[data-bank-difference-url]');
    if (bank) mountBankDifference(bank);
    dashboard.dataset.mounted = 'true';
}
