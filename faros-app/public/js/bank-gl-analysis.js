import {mountBankGlOpening} from './bank-gl-opening.js';
import {mountBankSummary} from './bank-summary-refresh.js';
import {createDisplayPoller} from './display-poller.js';
import {mountBankTraceExport} from './bank-gl-trace-export.js?v=20261228';

export function mountBankGlAnalysis(root) {
    mountBankTraceExport(root);
    let box = root.querySelector('[data-bank-gl-pending]');
    if (!box || box.dataset.polling) return;
    box.dataset.polling = 'true';
    const revision = box.dataset.sourceRevision, url = box.dataset.refreshUrl;
    const pageKey = location.pathname + location.search;
    const current = () => root.isConnected && box.isConnected && root.querySelector('[data-bank-gl-analysis]') === box
        && location.pathname + location.search === pageKey
        && (!revision || document.querySelector('[data-global-source]')?.dataset.sourceRevision === revision);
    const navigating = () => document.querySelector('#premium-shell[aria-busy="true"]');
    let failures = 0;
    function fail(reason) {
        if (!current()) return;
        box.querySelector('[data-gl-preparation-message]').textContent = reason === 'limit'
            ? 'Bukti belum siap. Pastikan worker rekonsiliasi aktif, lalu coba lagi.'
            : 'Bank-to-GL belum dapat dimuat. Periksa koneksi, sesi login, atau worker, lalu coba lagi.';
        box.querySelector('progress').hidden = true;
        box.querySelector('.premium-spinner').hidden = true;
        box.querySelector('[data-gl-preparation-retry]').hidden = false;
    }
    const poller = createDisplayPoller({current, failed: fail, attempts: 20, resumeImmediately: true,
        delay: () => failures ? Math.min(15000, 2000 * 2 ** Math.min(failures, 3)) : 2500,
        read: async signal => {
        if (navigating()) return true;
        let response;
        try {
            response = await fetch(url, {method: 'GET', credentials: 'same-origin', cache: 'no-store',
                headers: {'X-Requested-With': 'XMLHttpRequest', 'X-Faros-Bank-GL': '1'}, signal});
        } catch (error) {
            if (!current() || document.hidden) throw error;
            failures++;
            return true;
        }
        if (!current()) return false;
        if (navigating()) return true;
        if ([423, 429, 500, 502, 503, 504].includes(response.status)) {
            failures++;
            return true;
        }
        if (!response.ok || response.redirected) throw new Error('response');
        failures = 0;
        if (response.status === 204) return true;
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        if (!current()) return false;
        if (navigating()) return true;
        const next = page.querySelector('[data-bank-gl-analysis]');
        if (!next || next.dataset.sourceRevision !== revision) throw new Error('context');
        const scrollPositions = [...box.querySelectorAll('[data-gl-scroll]')]
            .filter(element => element.scrollTop || element.scrollLeft)
            .map(element => [element.dataset.glScroll, element.scrollLeft, element.scrollTop]);
        const oldSummary = root.querySelector('.bank-summary-wrap'), nextSummary = page.querySelector('.bank-summary-wrap');
        if (oldSummary && nextSummary) oldSummary.replaceWith(nextSummary);
        box.replaceWith(next); box = next;
        mountBankTraceExport(root);
        for (const [key, left, top] of scrollPositions) {
            box.querySelector(`[data-gl-scroll="${CSS.escape(key)}"]`)?.scrollTo(left, top);
        }
        mountBankGlOpening(root);
        if (box.hasAttribute('data-bank-gl-pending')) { box.dataset.polling = 'true'; bindRetry(); return true; }
        mountBankSummary(root); return false;
    }});
    function bindRetry() {
        box.querySelector('[data-gl-preparation-retry]')?.addEventListener('click', () => {
            failures = 0;
            box.querySelector('[data-gl-preparation-retry]').hidden = true;
            box.querySelector('progress').hidden = false;
            box.querySelector('.premium-spinner').hidden = false;
            poller.start(true);
        });
    }
    bindRetry(); poller.start();
}
