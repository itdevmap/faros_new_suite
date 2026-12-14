import {createDisplayPoller} from './display-poller.js';

export function mountBankConsolidation(root) {
    const panel = root.querySelector('[data-bank-consolidation]');
    if (!panel || panel.dataset.mounted) return;
    panel.dataset.mounted = '1';
    function expand(id, open) {
        const row = panel.querySelector(`#d2-company-${CSS.escape(id)}`);
        if (!row) return;
        row.hidden = !open;
        panel.querySelectorAll(`[data-d2-company="${CSS.escape(id)}"]`).forEach(b => b.setAttribute('aria-expanded', String(open)));
    }
    panel.querySelectorAll('[data-d2-company]').forEach(button => button.addEventListener('click', () => expand(button.dataset.d2Company, button.getAttribute('aria-expanded') !== 'true')));
    const all = panel.querySelector('[data-d2-expand]');
    all?.addEventListener('click', () => {
        const open = !all.dataset.expanded;
        panel.querySelectorAll('.d2-detail').forEach(row => expand(row.id.replace('d2-company-', ''), open));
        all.dataset.expanded = open ? '1' : '';
        all.textContent = open ? 'Saldo per Perusahaan' : 'Saldo per Rekening';
    });
    panel.querySelector('[data-d2-finalization]')?.addEventListener('click', () => { panel.querySelector('#d2-finalization').open = true; });
    if (panel.dataset.displayStatus !== 'PREPARING') return;
    const href = location.href;
    const revision = document.querySelector('[data-global-source]')?.dataset.sourceRevision;
    const poller = createDisplayPoller({attempts:30, delay:5000,
        current: () => panel.isConnected && location.href === href && revision === document.querySelector('[data-global-source]')?.dataset.sourceRevision,
        read: async signal => {
            const url = new URL(href); url.searchParams.set('refresh','1');
            const response = await fetch(url, {signal, credentials:'same-origin', cache:'no-store', headers:{Accept:'application/json'}});
            if (!response.ok || response.redirected) throw new Error('display');
            const state = await response.json();
            if (state.status === 'READY') { location.reload(); return false; }
            if (state.status !== 'PREPARING') throw new Error('preparation');
            return true;
        },
        failed: () => { panel.querySelector('[data-d2-message]').textContent = 'Ringkasan belum siap. Periksa worker rekonsiliasi atau muat ulang untuk mencoba kembali.'; }
    });
    poller.start();
}
