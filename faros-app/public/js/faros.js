'use strict';

document.addEventListener('submit', (event) => {
    if (event.defaultPrevented) return;
    const form = event.target.closest('[data-pending-form]');
    if (!form) return;
    const button = event.submitter || form.querySelector('button[type="submit"]');
    if (!button || form.dataset.submitting === 'true' || button.disabled) { event.preventDefault(); return; }
    form.dataset.submitting = 'true';
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    button.textContent = button.dataset.pendingLabel || 'Memproses…';
});

let navigation;
async function loadTab(url, push = true) {
    navigation?.abort();
    const request = new AbortController();
    navigation = request;
    const main = document.querySelector('.workspace-main');
    const status = document.getElementById('navigation-status');
    main.setAttribute('aria-busy', 'true');
    status.textContent = 'Memuat tab…';
    try {
        const response = await fetch(url, { signal: request.signal, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const content = page.querySelector('.workspace-main');
        if (!response.ok || !content) { window.location.assign(response.url || url); return; }
        main.replaceChildren(...content.childNodes);
        document.title = page.title;
        if (push) history.pushState({}, '', url);
        main.focus({ preventScroll: true });
        status.textContent = 'Tab selesai dimuat.';
    } catch (error) {
        if (error.name !== 'AbortError') window.location.assign(url);
    } finally {
        if (navigation === request) main.removeAttribute('aria-busy');
    }
}
document.addEventListener('click', (event) => {
    const link = event.target.closest('a[data-tab-link]');
    if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    loadTab(link.href);
});
window.addEventListener('popstate', () => {
    if (document.querySelector('.workspace-main')) loadTab(location.href, false);
});
window.addEventListener('pageshow', (event) => {
    // Restore a submitted form from BFCache; policy-disabled actions are not pending work.
    if (event.persisted && document.querySelector('[data-pending-form][data-submitting="true"]')) {
        window.location.reload();
    }
});
