import { createDisplayPoller } from './display-poller.js';

export function mountBankIssueDisplay(root) {
    const panel = root.querySelector('[data-bank-issue-panel]');
    const pending = panel?.querySelector('[data-bank-issue-pending]');
    if (!pending || pending.dataset.polling) return;
    pending.dataset.polling = 'true';

    const revision = panel.dataset.sourceRevision;
    const current = () => panel.isConnected && root.querySelector('[data-bank-issue-panel]') === panel
        && !root.matches('[aria-busy="true"]')
        && (!revision || root.querySelector('[data-global-source]')?.dataset.sourceRevision === revision);

    createDisplayPoller({
        current,
        attempts: 96,
        delay: 2000,
        failed: reason => {
            pending.querySelector('[data-bank-issue-message]').textContent = reason === 'limit'
                ? 'Bukti masih diperiksa. Muat ulang temuan untuk mengecek lagi.'
                : 'Pembaruan otomatis terhenti. Muat ulang temuan untuk mencoba lagi.';
        },
        read: async signal => {
            const response = await fetch(pending.dataset.refreshUrl, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'X-Faros-Bank-Issues': '1' },
                signal,
            });
            if (!current()) return false;
            if (!response.ok || response.redirected) throw new Error('Temuan');
            if (response.status === 204) return true;
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (!current()) return false;
            const next = page.querySelector('[data-bank-issue-panel]');
            if (!next || next.dataset.sourceRevision !== revision) throw new Error('Sumber Temuan');
            // Keep the original filters and any unsubmitted edits while the evidence is prepared.
            pending.replaceWith(...Array.from(next.children).filter(child => child.matches('.bank-document-results, .control-feedback')));
            return false;
        },
    }).start();
}
