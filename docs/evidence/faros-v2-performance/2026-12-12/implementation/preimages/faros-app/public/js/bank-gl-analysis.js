import {mountBankGlOpening} from './bank-gl-opening.js';
import {mountBankSummary} from './bank-summary-refresh.js';

/* Bounded GET-only refresh; never repeats a financial action or changes global source. */
export function mountBankGlAnalysis(root) {
    let box = root.querySelector('[data-bank-gl-pending]');
    if (!box || box.dataset.polling) return;
    box.dataset.polling = 'true';
    const revision = box.dataset.sourceRevision;
    const url = box.dataset.refreshUrl;
    let attempts = 0, running = false, timer;
    const controller = new AbortController();
    const current = () => root.isConnected && box.isConnected
        && root.querySelector('[data-bank-gl-analysis]') === box
        && !document.querySelector('#premium-shell[aria-busy="true"]')
        && (!revision || document.querySelector('[data-global-source]')?.dataset.sourceRevision === revision);
    function fail(message) {
        if (!current()) return;
        box.querySelector('[data-gl-preparation-message]').textContent = message;
        box.querySelector('[data-gl-preparation-retry]').hidden = false;
        box.querySelector('progress').hidden = true;
        box.querySelector('.premium-spinner').hidden = true;
    }
    function bindRetry() {
        box.querySelector('[data-gl-preparation-retry]')?.addEventListener('click', () => {
            if (running) return;
            attempts = 0;
            box.querySelector('[data-gl-preparation-retry]').hidden = true;
            box.querySelector('progress').hidden = false;
            box.querySelector('.premium-spinner').hidden = false;
            void poll();
        });
    }
    async function poll() {
        if (!current() || running) return;
        if (++attempts > 20) { fail('Bukti belum siap. Pastikan worker rekonsiliasi aktif, lalu coba lagi.'); return; }
        running = true;
        try {
            const response = await fetch(url, {method: 'GET', credentials: 'same-origin', cache: 'no-store',
                headers: {'X-Requested-With': 'XMLHttpRequest'},
                signal: AbortSignal.any([controller.signal, AbortSignal.timeout(15000)])});
            if (!current()) return;
            if (!response.ok || response.redirected) throw new Error('response');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (!current()) return;
            const next = page.querySelector('[data-bank-gl-analysis]');
            if (!next || next.dataset.sourceRevision !== revision) throw new Error('context');
            // Only replace display components from the same authorized page/context.
            const oldSummary = root.querySelector('.bank-summary-wrap');
            const nextSummary = page.querySelector('.bank-summary-wrap');
            if (oldSummary && nextSummary) oldSummary.replaceWith(nextSummary);
            box.replaceWith(next);
            box = next;
            mountBankGlOpening(root);
            if (box.hasAttribute('data-bank-gl-pending')) {
                box.dataset.polling = 'true';
                bindRetry();
                timer = setTimeout(poll, 3000);
            } else {
                mountBankSummary(root);
            }
        } catch {
            fail('Bank-to-GL belum dapat dimuat. Periksa koneksi, sesi login, atau worker, lalu coba lagi.');
        } finally { running = false; }
    }
    bindRetry();
    timer = setTimeout(poll, 3000);
    window.addEventListener('pagehide', () => { clearTimeout(timer); controller.abort(); }, {once: true});
}
