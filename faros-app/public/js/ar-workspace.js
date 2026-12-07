/** Refresh a pending cached-source analysis, without submitting forms or syncing SAP. */
const starts = new Map();
export function mount(root) {
    const pending = root.querySelector('[data-ar-analysis-pending]');
    if (!pending) return;
    const key = pending.dataset.arAnalysisPending;
    if (!starts.has(key)) starts.set(key, Date.now());
    const started = starts.get(key);
    const timer = setInterval(() => {
        if (!root.isConnected || Date.now() - started > 120000) { clearInterval(timer); return; }
        if (document.visibilityState !== 'visible' || root.querySelector('input:focus,textarea:focus,select:focus')) return;
        clearInterval(timer);
        const refresh = root.querySelector('[data-refresh-preview]');
        if (refresh) refresh.click();
    }, 10000);
}
