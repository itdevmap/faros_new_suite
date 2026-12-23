/* Lifecycle for display GETs only. Never replays a financial action. */
export function createDisplayPoller({current, read, failed, attempts: limit, delay = 3000, timeout = 15000, resumeImmediately = false}) {
    let timer, controller, attempts = 0, running = false, stopped = true, disposed = false, suspended = false;
    const observer = new MutationObserver(() => { if (!current()) dispose(); });
    observer.observe(document.documentElement, {subtree: true, childList: true, attributes: true, attributeFilter: ['data-source-revision']});
    function dispose() {
        disposed = true; stopped = true; clearTimeout(timer); controller?.abort(); observer.disconnect();
        document.removeEventListener('visibilitychange', visibility);
        window.removeEventListener('pagehide', pagehide); window.removeEventListener('pageshow', pageshow);
    }
    function schedule(wait = typeof delay === 'function' ? delay() : delay) {
        clearTimeout(timer); timer = undefined;
        if (!disposed && !stopped && !suspended && !document.hidden) timer = setTimeout(() => { timer = undefined; void poll(); }, wait);
    }
    async function poll() {
        if (disposed || stopped || running || suspended || document.hidden) return;
        if (!current()) { dispose(); return; }
        if (++attempts > limit) { stopped = true; failed('limit'); return; }
        running = true; controller = new AbortController();
        try {
            const pending = await read(AbortSignal.any([controller.signal, AbortSignal.timeout(timeout)]));
            if (!current()) { dispose(); return; }
            if (pending) schedule(); else dispose();
        } catch {
            if (disposed || !current()) { dispose(); return; }
            if (suspended || document.hidden) return;
            stopped = true; failed('request');
        } finally {
            running = false; controller = undefined;
            if (!stopped && !disposed && !suspended && !document.hidden && !timer) schedule();
        }
    }
    function visibility() {
        clearTimeout(timer); timer = undefined;
        if (document.hidden) controller?.abort(); else if (!stopped) schedule(resumeImmediately ? 0 : undefined);
    }
    function pagehide(event) {
        if (!resumeImmediately || !event.persisted) { dispose(); return; }
        suspended = true; clearTimeout(timer); timer = undefined; controller?.abort();
    }
    function pageshow(event) {
        if (!event.persisted || !suspended) return;
        suspended = false; schedule(0);
    }
    document.addEventListener('visibilitychange', visibility);
    window.addEventListener('pagehide', pagehide);
    if (resumeImmediately) window.addEventListener('pageshow', pageshow);
    return {start(reset = false) {
        if (disposed || running || !current()) return;
        if (reset) attempts = 0;
        stopped = false; schedule(reset ? 0 : undefined);
    }, dispose};
}
