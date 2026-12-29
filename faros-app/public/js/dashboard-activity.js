import {createDisplayPoller} from './display-poller.js?v=20261219-bank-live';

export function mount(root) {
    const feed = root.querySelector('[data-feed-pending]');
    if (!feed || feed.dataset.feedMounted) return;
    feed.dataset.feedMounted = 'true';
    const href = location.href, revision = feed.dataset.feedRevision;
    const current = () => feed.isConnected && location.href === href
        && document.querySelector('[data-global-source]')?.dataset.sourceRevision === revision;
    const failed = () => { feed.setAttribute('aria-busy', 'false'); feed.querySelector('[data-feed-error]').hidden = false; };
    const poller = createDisplayPoller({current, attempts: Infinity, timeout: 65000, resumeImmediately: true, failed,
        read: async signal => {
            const url = new URL(feed.dataset.feedUrl, location.href);
            if (url.origin !== location.origin || document.querySelector('#premium-shell[aria-busy="true"]')) throw new Error('navigation');
            const response = await fetch(url, {signal, credentials: 'same-origin', redirect: 'manual', cache: 'no-store',
                headers: {Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest'}});
            if (!current()) return false;
            if (!response.ok || !response.headers.get('Content-Type')?.includes('text/html')) throw new Error('response');
            const html = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = html.querySelector('[data-dashboard-feed]:not([data-feed-pending])');
            if (!current()) return false;
            if (!next || next.dataset.feedRevision !== revision) throw new Error('scope');
            feed.replaceWith(next);
            return false;
        },
    });
    feed.querySelector('[data-feed-retry]').addEventListener('click', () => {
        feed.querySelector('[data-feed-error]').hidden = true; feed.setAttribute('aria-busy', 'true'); poller.start(true);
    });
    poller.start(true);
}
