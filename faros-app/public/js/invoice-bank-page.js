import {createDisplayPoller} from './display-poller.js?v=20261219-bank-live';
import {mountDateFilters} from './period-filters.js?v=20261222-shared-period';

export function mount(root) {
    const page = root.querySelector('[data-invoice-bank-deferred]');
    if (!page || page.dataset.loading) return;
    page.dataset.loading = 'true';
    const href = location.href, revision = page.dataset.invoiceBankRevision;
    const retry = page.querySelector('[data-invoice-bank-retry]');
    const message = page.querySelector('[data-invoice-bank-message]');
    const current = () => page.isConnected && location.href === href
        && document.querySelector('[data-global-source]')?.dataset.sourceRevision === revision;
    const poller = createDisplayPoller({current, attempts: Infinity, timeout: 65000, resumeImmediately: true,
        failed: () => { page.setAttribute('aria-busy', 'false'); message.textContent = 'Hubungan invoice dan bank belum dapat dimuat. Silakan coba lagi.'; retry.hidden = false; },
        read: async signal => {
            if (document.querySelector('#premium-shell[aria-busy="true"]')) throw new Error('navigation');
            const url = new URL(page.dataset.invoiceBankUrl, location.href);
            if (url.origin !== location.origin) throw new Error('origin');
            const response = await fetch(url, {signal, credentials: 'same-origin', cache: 'no-store', redirect: 'manual',
                headers: {Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest'}});
            if (!current()) return false;
            if (!response.ok || !response.headers.get('Content-Type')?.includes('text/html')) throw new Error('response');
            const html = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = html.querySelector('[data-invoice-bank]');
            if (!current()) return false;
            if (!next || next.hasAttribute('data-invoice-bank-deferred') || next.dataset.invoiceBankRevision !== revision) throw new Error('scope');
            if (document.querySelector('#premium-shell[aria-busy="true"]')) throw new Error('navigation');
            for (const notice of [...page.querySelectorAll('[data-page-notice]')].reverse()) next.prepend(notice.cloneNode(true));
            page.replaceWith(next);
            mountDateFilters(root);
            return false;
        },
    });
    const start = () => {
        if (!current()) return;
        if (document.querySelector('#premium-shell[aria-busy="true"]')) requestAnimationFrame(start);
        else poller.start(true);
    };
    retry.addEventListener('click', () => { retry.hidden = true; page.setAttribute('aria-busy', 'true'); message.textContent = 'Memuat hubungan invoice dan bank...'; start(); });
    requestAnimationFrame(() => requestAnimationFrame(start));
}
