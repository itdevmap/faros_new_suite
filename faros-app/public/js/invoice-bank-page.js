import {createDisplayPoller} from './display-poller.js?v=20261219-bank-live';
import {mountDateFilters} from './period-filters.js?v=20261222-shared-period';

function hydrate(root) {
    const page = root.querySelector('[data-invoice-bank-deferred]');
    if (!page || page.dataset.loading) return;
    page.dataset.loading = 'true';
    const href = location.href, revision = page.dataset.invoiceBankRevision;
    const retry = page.querySelector('[data-invoice-bank-retry]');
    const message = page.querySelector('[data-invoice-bank-message]');
    const current = () => page.isConnected && !page.dataset.invoiceBankNavigating && location.href === href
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
            mount(root);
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

export function mount(root) {
    const page = root.querySelector('[data-invoice-bank]');
    if (!page || page.dataset.invoiceBankMounted) return;
    page.dataset.invoiceBankMounted = 'true';
    let controller, sequence = 0;
    const revision = page.dataset.invoiceBankRevision;
    const current = () => page.isConnected && document.querySelector('[data-global-source]')?.dataset.sourceRevision === revision
        && !document.querySelector('#premium-shell[aria-busy="true"]');
    async function navigate(destination) {
        const url = new URL(destination, location.href), initialHref = location.href;
        if (url.origin !== location.origin || url.pathname !== location.pathname || !current()) return;
        controller?.abort(); controller = new AbortController(); const request = ++sequence;
        page.dataset.invoiceBankNavigating = 'true';
        const scroll = page.querySelector('.invoice-bank-table-scroll');
        const position = window.scrollY;
        page.setAttribute('aria-busy', 'true');
        page.querySelector('[data-invoice-bank-navigation-error]').hidden = true;
        const publicUrl = new URL(url);
        url.searchParams.set('invoice_bank_content', '1'); url.searchParams.set('invoice_bank_revision', revision);
        try {
            const response = await fetch(url, {signal: AbortSignal.any([controller.signal, AbortSignal.timeout(65000)]),
                credentials: 'same-origin', cache: 'no-store', redirect: 'manual', headers: {Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest'}});
            if (!current() || request !== sequence || location.href !== initialHref) return;
            if (!response.ok || !response.headers.get('Content-Type')?.includes('text/html')) throw new Error('response');
            const html = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = html.querySelector('[data-invoice-bank]');
            if (!current() || request !== sequence || location.href !== initialHref) return;
            if (!next || next.hasAttribute('data-invoice-bank-deferred') || next.dataset.invoiceBankRevision !== revision) throw new Error('scope');
            const left = scroll?.scrollLeft || 0;
            page.replaceWith(next); history.pushState({}, '', publicUrl);
            const nextScroll = next.querySelector('.invoice-bank-table-scroll');
            if (nextScroll) nextScroll.scrollLeft = left;
            mount(root); window.scrollTo({top: position, behavior: 'instant'});
        } catch (error) {
            if (current() && request === sequence && error.name !== 'AbortError') page.querySelector('[data-invoice-bank-navigation-error]').hidden = false;
        } finally {
            if (request === sequence) page.removeAttribute('aria-busy');
        }
    }
    page.addEventListener('click', event => {
        const link = event.target.closest('[data-invoice-bank-nav]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault(); void navigate(link.href);
    });
    page.querySelector('[data-invoice-bank-filter]')?.addEventListener('submit', event => {
        event.preventDefault();
        const url = new URL(event.target.action, location.href);
        url.search = new URLSearchParams(new FormData(event.target)).toString();
        void navigate(url);
    });
    if (page.hasAttribute('data-invoice-bank-deferred')) hydrate(root);
}
