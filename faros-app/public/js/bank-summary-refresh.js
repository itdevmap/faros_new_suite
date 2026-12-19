import {createDisplayPoller} from './display-poller.js';

export function mountBankSummary(root) {
    const box = root.querySelector('[data-bank-summary-pending]');
    if (!box || box.dataset.polling) return;
    box.dataset.polling = 'true';
    const revision = box.dataset.sourceRevision;
    const current = () => box.isConnected && (!revision || document.querySelector('[data-global-source]')?.dataset.sourceRevision === revision);
    const poller = createDisplayPoller({current, attempts: 120, delay: 2000, timeout: 30000, failed: reason => {
        if (!current()) return;
        const retry = box.querySelector('[data-summary-retry]'), message = box.querySelector('[data-summary-progress]'), progress = box.querySelector('progress');
        message.textContent = reason === 'limit' ? 'Bukti belum siap. Pastikan worker rekonsiliasi aktif, lalu coba lagi.' : 'Ringkasan belum dapat dimuat. Periksa koneksi atau worker, lalu coba lagi.';
        progress.hidden = true; retry.hidden = false;
    }, read: async signal => {
        const response = await fetch(box.dataset.summaryUrl, {method: 'GET', headers: {Accept: 'application/json'}, credentials: 'same-origin', cache: 'no-store', signal});
        if (!current()) return false;
        if (!response.ok || response.redirected) throw new Error('response');
        const data = await response.json();
        if (!current()) return false;
        if (revision && data.source_revision !== revision) throw new Error('source');
        const template = document.createElement('template'); template.innerHTML = data.html;
        const next = template.content.querySelector('.bank-summary-wrap');
        if (!next) throw new Error('summary');
        const details = box.querySelector('[data-bank-summary-details]');
        const nextDetails = next.querySelector('[data-bank-summary-details]');
        const accountsScroll = details?.querySelector('.bank-movement-accounts')?.scrollTop ?? 0;
        const restoreFocus = details?.querySelector('summary') === document.activeElement;
        if (nextDetails) nextDetails.open = details?.open ?? false;
        // Show each verified account immediately; retain the polling root while others warm.
        if (data.pending) box.replaceChildren(...next.childNodes);
        else box.replaceWith(next);
        const accounts = nextDetails?.querySelector('.bank-movement-accounts');
        if (accounts) accounts.scrollTop = accountsScroll;
        if (restoreFocus) nextDetails?.querySelector('summary')?.focus({preventScroll: true});
        return data.pending;
    }});
    box.addEventListener('click', event => {
        const retry = event.target.closest('[data-summary-retry]');
        if (!retry) return;
        retry.hidden = true; box.querySelector('progress').hidden = false;
        box.querySelector('[data-summary-progress]').textContent = 'Menyiapkan bukti sumber…'; poller.start(true);
    });
    poller.start();
}
