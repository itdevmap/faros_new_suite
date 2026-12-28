import {createDisplayPoller} from './display-poller.js?v=20261219-bank-live';
import {mountDateFilters} from './period-filters.js?v=20261222-shared-period';

export function mount(root) {
    const page = root.querySelector('[data-bank-page-deferred]');
    if (!page || page.dataset.pageLoading) return;
    page.dataset.pageLoading = 'true';
    const href = location.href, revision = page.dataset.bankSourceRevision;
    const message = page.querySelector('[data-bank-page-message]');
    const retry = page.querySelector('[data-bank-page-retry]');
    const current = () => page.isConnected && location.href === href
        && document.querySelector('[data-global-source]')?.dataset.sourceRevision === revision;
    const poller = createDisplayPoller({
        // Success disposes and errors stop; cancelled hidden-tab reads may resume.
        current, attempts: Infinity, timeout: 65000, resumeImmediately: true,
        failed: () => {
            page.setAttribute('aria-busy', 'false');
            message.textContent = 'Data rekonsiliasi belum dapat dimuat. Anda tetap dapat membuka menu lain.';
            retry.hidden = false;
        },
        read: async signal => {
            if (document.querySelector('#premium-shell[aria-busy="true"]')) throw new Error('navigation');
            const url = new URL(page.dataset.bankLoadUrl, location.href);
            if (url.origin !== location.origin) throw new Error('origin');
            const response = await fetch(url, {signal, credentials: 'same-origin', cache: 'no-store', redirect: 'manual',
                headers: {Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest'}});
            if (!current()) return false;
            if (!response.ok || !response.headers.get('Content-Type')?.includes('text/html')) throw new Error('response');
            const html = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = html.querySelector('[data-bank-workspace]');
            if (!current()) return false;
            if (!next || next.hasAttribute('data-bank-page-deferred') || next.dataset.bankSourceRevision !== revision) throw new Error('scope');
            const {mountBankWorkspaceContent} = await import('./operations-v3.js?v=20261228-progressive-bank');
            if (!current()) return false;
            if (document.querySelector('#premium-shell[aria-busy="true"]')) throw new Error('navigation');
            for (const notice of [...page.querySelectorAll('[data-page-notice]')].reverse()) {
                if ([...next.querySelectorAll('[data-page-notice]')].some(item => item.textContent.trim() === notice.textContent.trim())) continue;
                next.querySelector('.bank-workspace-content').prepend(notice.cloneNode(true));
            }
            page.replaceWith(next);
            mountDateFilters(root);
            mountBankWorkspaceContent(root);
            if (root.querySelector('[data-v2-reconciliation]')) (await import('./reconciliation-v2.js')).mount(root);
            if (location.hash === '#bank-transfer') root.querySelector('[data-control-dialog="bank-transfer"]')?.click();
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
        page.setAttribute('aria-busy', 'true');
        message.textContent = 'Memuat data rekonsiliasi… Menu sudah dapat digunakan.';
        startWhenReady();
    });
    requestAnimationFrame(() => requestAnimationFrame(startWhenReady));
}
