import { createDisplayPoller } from './display-poller.js?v=20261219-bank-live';
import { mountDashboardDisplay } from './dashboard-display.js?v=20261222-summary-recovery';
import { mountDateFilters } from './period-filters.js?v=20261222-shared-period';

function mountDeferredDashboard(dashboard, root) {
    const href = location.href;
    const revision = dashboard.dataset.dashboardSourceRevision;
    const message = dashboard.querySelector('[data-dashboard-hydration-message]');
    const retry = dashboard.querySelector('[data-dashboard-hydration-retry]');
    const current = () => dashboard.isConnected && location.href === href
        && document.querySelector('[data-global-source]')?.dataset.sourceRevision === revision;
    const failed = () => {
        dashboard.setAttribute('aria-busy', 'false');
        message.textContent = 'Data Dashboard belum dapat dimuat. Anda tetap dapat membuka menu lain.';
        retry.hidden = false;
    };
    const poller = createDisplayPoller({
        // Success disposes and errors stop; cancelled hidden-tab reads may resume.
        current, attempts: Infinity, timeout: 65000, resumeImmediately: true,
        failed,
        read: async signal => {
            if (document.querySelector('#premium-shell[aria-busy="true"]')) throw new Error('navigation');
            const url = new URL(dashboard.dataset.dashboardLoadUrl, location.href);
            if (url.origin !== location.origin) throw new Error('origin');
            const response = await fetch(url, {signal, credentials: 'same-origin', cache: 'no-store', redirect: 'manual',
                headers: {Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest'}});
            if (!current()) return false;
            if (!response.ok || !response.headers.get('Content-Type')?.includes('text/html')) throw new Error('response');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = page.querySelector('[data-live-dashboard]');
            if (!current()) return false;
            if (!next || next.hasAttribute('data-dashboard-deferred') || next.dataset.dashboardSourceRevision !== revision) throw new Error('scope');
            if (document.querySelector('#premium-shell[aria-busy="true"]')) throw new Error('navigation');
            let anchor = next.querySelector('.v3-page-header');
            for (const notice of dashboard.querySelectorAll('[data-page-notice]')) {
                if ([...next.querySelectorAll('[data-page-notice]')].some(item => item.textContent.trim() === notice.textContent.trim())) continue;
                const copy = notice.cloneNode(true);
                anchor.after(copy); anchor = copy;
            }
            const period = document.querySelector('[data-dashboard-period-control]');
            const nextPeriod = page.querySelector('[data-dashboard-period-control]');
            if (period && nextPeriod && !period.open && !period.contains(document.activeElement)) {
                period.replaceWith(nextPeriod);
                mountDateFilters(root);
            }
            dashboard.replaceWith(next);
            mount(root);
            mountDashboardDisplay(root);
            return false;
        },
    });
    const startWhenReady = () => {
        if (!current()) return;
        if (document.querySelector('#premium-shell[aria-busy="true"]')) requestAnimationFrame(startWhenReady);
        else poller.start(true);
    };
    retry.addEventListener('click', () => {
        retry.hidden = true;
        dashboard.setAttribute('aria-busy', 'true');
        message.textContent = 'Memuat data Dashboard… Menu sudah dapat digunakan.';
        startWhenReady();
    });
    // Allow the native workspace to paint before starting the financial read.
    requestAnimationFrame(() => requestAnimationFrame(startWhenReady));
}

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
    const dashboard = root.querySelector('[data-live-dashboard]');
    if (!dashboard || dashboard.dataset.mounted) return;
    dashboard.dataset.mounted = 'true';
    if (dashboard.hasAttribute('data-dashboard-deferred')) {
        mountDeferredDashboard(dashboard, root);
        return;
    }
    const bank = dashboard.querySelector('[data-bank-difference-url]');
    if (bank) mountBankDifference(bank);
}
