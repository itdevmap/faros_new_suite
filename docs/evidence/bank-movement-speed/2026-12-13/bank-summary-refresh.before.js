import {createDisplayPoller} from './display-poller.js';

export function mountBankSummary(root) {
    const box = root.querySelector('[data-bank-summary-pending]');
    if (!box || box.dataset.polling) return;
    box.dataset.polling = 'true';
    const revision = box.dataset.sourceRevision;
    const current = () => box.isConnected && (!revision || document.querySelector('[data-global-source]')?.dataset.sourceRevision === revision);
    const retry = box.querySelector('[data-summary-retry]'), message = box.querySelector('[data-summary-progress]'), progress = box.querySelector('progress');
    const poller = createDisplayPoller({current, attempts: 30, delay: 2000, failed: reason => {
        if (!current()) return;
        message.textContent = reason === 'limit' ? 'Bukti belum siap. Pastikan worker rekonsiliasi aktif, lalu coba lagi.' : 'Ringkasan belum dapat dimuat. Periksa koneksi atau worker, lalu coba lagi.';
        progress.hidden = true; retry.hidden = false;
    }, read: async signal => {
        const response = await fetch(box.dataset.summaryUrl, {method: 'GET', headers: {Accept: 'application/json'}, credentials: 'same-origin', cache: 'no-store', signal});
        if (!current()) return false;
        if (!response.ok || response.redirected) throw new Error('response');
        const data = await response.json();
        if (!current()) return false;
        if (revision && data.source_revision !== revision) throw new Error('source');
        if (data.pending) return true;
        const template = document.createElement('template'); template.innerHTML = data.html;
        const next = template.content.querySelector('.bank-summary-wrap');
        if (!next) throw new Error('summary');
        box.replaceWith(next); return false;
    }});
    retry.addEventListener('click', () => { retry.hidden = true; progress.hidden = false; message.textContent = 'Menyiapkan bukti sumber…'; poller.start(true); });
    poller.start();
}
