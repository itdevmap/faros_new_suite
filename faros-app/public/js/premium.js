/* Shared workspace navigation and server-backed module mounting. */
(() => {
    'use strict';
    let navigating = false;
    let pendingNavigation = null;
    let navigationScroll = null;
    let retryUrl = null;
    const $ = (selector) => document.querySelector(selector);
    const scrollStorageKey = 'faros.workspace.scroll';
    const scrollRegions = ['.wb-list', '.wb-table-wrap', '.wb-detail', '.ar-filters',
        '.ar-invoice-list > .ar-table-scroll', '.ar-detail-content', '.ar-status-tabs', '[data-gl-scroll]',
        '.bank-document-modal-body', '.statement-inbox-dialog-body'];
    const filterDisclosures = 'details.canonical-source-filters, details.ar-advanced-filters';
    let displayedUrl = new URL(location.href);

    function sameWorkspace(url) {
        return url.origin === location.origin && url.pathname === displayedUrl.pathname && !url.hash;
    }

    function captureScroll() {
        const panels = scrollRegions.flatMap(selector => [...document.querySelectorAll(selector)]
            .map((element, index) => ({selector, index, top: element.scrollTop, left: element.scrollLeft,
                key: element.dataset.scrollKey})));
        const disclosures = [...document.querySelectorAll(filterDisclosures)].map(element => element.open);
        return {path: displayedUrl.pathname, at: Date.now(),
            x: window.scrollX, y: window.scrollY, panels, disclosures};
    }

    async function restoreScroll(state) {
        if (!state || state.path !== location.pathname) return;
        document.querySelectorAll(filterDisclosures).forEach((element, index) => {
            if (state.disclosures[index] !== undefined) element.open = state.disclosures[index];
        });
        await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
        for (const panel of state.panels) {
            const element = document.querySelectorAll(panel.selector)[panel.index];
            if (!element) continue;
            const changedRows = element.dataset.scrollKey !== undefined && element.dataset.scrollKey !== panel.key;
            element.scrollTo({top: changedRows ? 0 : panel.top, left: panel.left, behavior: 'instant'});
        }
        window.scrollTo({top: state.y, left: state.x, behavior: 'instant'});
    }

    function waitForStyles(root) {
        return Promise.all([...root.querySelectorAll('link[rel="stylesheet"]')].map(link =>
            new Promise(resolve => {
                if (link.sheet) return resolve();
                link.addEventListener('load', resolve, {once: true});
                link.addEventListener('error', resolve, {once: true});
            })));
    }

    function isBankPanelRead(url) {
        return displayedUrl.pathname === '/workspace/bank' && url.pathname === displayedUrl.pathname
            && (url.searchParams.get('tab') || 'Matching') === 'Matching' && !url.hash
            && !url.searchParams.has('case_id') && !displayedUrl.searchParams.has('case_id')
            && !!$('[data-bank-workbench]');
    }

    function bankPanelPatch(next) {
        const current = $('[data-bank-workbench]'), replacement = next.querySelector('[data-bank-workbench]');
        if (!current || !replacement) return null;
        // An older mounted page may still contain retired panels outside the workbench.
        // Replace the full workspace once so a partial detail update cannot retain them.
        if (current.closest('[data-bank-workspace]')?.querySelector('#bank-batch-approval, #bank-review-approval, .bank-case-history')) return null;
        const scope = ['account', 'snapshot', 'cutoff', 'sourceRevision', 'periodStart', 'periodEnd', 'environment'];
        if (scope.some(key => !current.dataset[key] || current.dataset[key] !== replacement.dataset[key])) return null;
        if (!replacement.querySelector('.wb-list') || !replacement.querySelector('.wb-detail')) return null;
        return {current, replacement};
    }

    function replaceBankPanels({current, replacement}, destination) {
        const listKey = url => {
            const defaults = {q: '', matching_status: '', page: '1', per_page: '15', gl_key: '', issue_evidence: '0'};
            return JSON.stringify(Object.entries(defaults).map(([key, value]) => url.searchParams.get(key) || value));
        };
        const rows = node => [...node.querySelectorAll('[data-bank-mutation]')].map(row => row.dataset.bankMutation).join(',');
        // Retain the table and search controls when only the selected transaction changes.
        if (listKey(displayedUrl) === listKey(destination) && rows(current) === rows(replacement)) {
            const list = current.querySelector('.wb-list'), nextList = replacement.querySelector('.wb-list');
            list.querySelector('tbody').replaceChildren(...nextList.querySelector('tbody').childNodes);
            replacement.querySelector('.wb-list').replaceWith(list);
        }
        const operations = current.querySelector('.wb-operations');
        if (operations) replacement.querySelector('.wb-operations')?.replaceWith(operations);
        showBankDetailLoading(replacement.querySelector('.wb-detail'));
        const styled = waitForStyles(replacement);
        current.replaceWith(replacement);
        return styled;
    }

    function showBankDetailLoading(detail) {
        detail.inert = true;
        detail.setAttribute('aria-busy', 'true');
        const loading = document.createElement('div');
        loading.className = 'wb-detail-loading';
        loading.setAttribute('role', 'status');
        const spinner = document.createElement('span');
        spinner.className = 'premium-spinner';
        spinner.setAttribute('aria-hidden', 'true');
        const message = document.createElement('span');
        message.textContent = 'Memuat detail mutasi…';
        loading.append(spinner, message);
        detail.querySelector('.wb-card-header').after(loading);
        return message;
    }

    function toast(text, error = false) {
        const target = $('[data-preview-toast]');
        target.replaceChildren();
        const message = document.createElement('span');
        message.textContent = text;
        const close = document.createElement('button');
        close.type = 'button';
        close.dataset.dismissToast = '';
        close.setAttribute('aria-label', 'Tutup notifikasi');
        close.textContent = '×';
        target.append(message, close);
        target.classList.toggle('error', error);
        target.hidden = false;
        // No timer-based processing claims. Message remains until the next interaction.
    }

    function requestState(text, error = false, retryLabel = 'Coba lagi') {
        const target = $('[data-request-status]');
        target.replaceChildren();
        if (!error) {
            const spinner = document.createElement('span');
            spinner.className = 'premium-spinner';
            spinner.setAttribute('aria-hidden', 'true');
            target.append(spinner);
        }
        target.append(document.createTextNode(text));
        target.classList.toggle('error', error);
        target.hidden = false;
        if (error && retryUrl) {
            const retry = document.createElement('button');
            retry.type = 'button';
            retry.dataset.retryPreview = '';
            retry.textContent = retryLabel;
            target.append(retry);
        }
    }

    function openLogin() {
        location.assign($('meta[name="faros-login-url"]').content);
    }

    let navigationController = null;
    let navigationWrites = false;

    async function navigate(url, push = true, refreshed = false, postForm = null, historyScroll = null) {
        const destination = new URL(url, location.href);
        if (destination.origin !== location.origin) return;
        const privateSearch = postForm?.matches('form[role="search"]');
        const submitLabel = postForm?.querySelector('button')?.textContent;
        const bankSelection = !postForm && destination.pathname === '/workspace/bank' && destination.searchParams.get('tab') === 'Matching' && destination.searchParams.has('bank_transaction_id');
        if (navigating) {
            if (!postForm) {
                pendingNavigation = {url: destination.href, push, refreshed, historyScroll: historyScroll || navigationScroll};
                // Superseded display GETs do not hold the next navigation hostage.
                // A POST is always allowed to finish and is never replayed here.
                if (!navigationWrites) navigationController?.abort();
            }
            if (postForm) toast('Tunggu sampai halaman selesai dimuat.');
            return;
        }
        navigating = true;
        navigationWrites = Boolean(postForm);
        navigationController = new AbortController();
        // Capture before the loading notice changes page height or browser scroll anchoring.
        const previousPosition = captureScroll();
        navigationScroll = historyScroll || previousPosition;
        retryUrl = postForm ? null : destination.href;
        const shell = $('#premium-shell');
        const panelRead = !postForm && !refreshed && isBankPanelRead(destination);
        shell.classList.toggle('premium-shell-loading', !panelRead);
        shell.classList.toggle('premium-bank-selecting', bankSelection && !panelRead);
        shell.setAttribute('aria-busy', 'true');
        document.querySelectorAll('[data-refresh-preview]').forEach((button) => { button.disabled = true; });
        if(postForm){postForm.querySelector('button').disabled=true;postForm.querySelector('button').textContent=privateSearch?'Mencari…':'Menerapkan…';$('#main-content').inert=true;}
        let panelStatus, panelHeading;
        if (panelRead) {
            $('[data-request-status]').hidden = true;
            panelStatus = showBankDetailLoading($('.wb-detail'));
        } else requestState('Memuat data FAROS…');
        const monitoredView = !postForm && /^\/(?:dashboard(?:\/konsolidasi-saldo-bank)?|workspace\/(?:statements|bank|ar|ap))\/?$/.test(destination.pathname);
        const budget = Number($('meta[name="faros-view-budget-ms"]')?.content);
        const waitNotice = monitoredView && budget > 0
            ? window.setTimeout(() => {
                if (shell.isConnected && !pendingNavigation) {
                    if (panelStatus) panelStatus.textContent = 'Detail masih dimuat…';
                    else requestState('Halaman masih dimuat. Data akan tampil setelah siap.');
                }
            }, budget)
            : undefined;
        try {
            const response = await fetch(destination, { signal: navigationController.signal, method:postForm?'POST':'GET', body:postForm?new FormData(postForm):undefined, headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' });
            if (response.status === 401 || response.headers.get('X-Faros-Session-Expired') === '1') {
                pendingNavigation = null;
                openLogin();
                return;
            }
            if (response.status === 419) {
                pendingNavigation = null;
                retryUrl = location.href;
                requestState('Sesi formulir telah berakhir. Muat ulang halaman sebelum melanjutkan.', true, 'Muat ulang');
                $('[data-request-status]')?.setAttribute('role', 'alert');
                return;
            }
            if((response.status===423&&response.headers.get('X-Faros-Session-Busy')==='1')||(response.status===503&&response.headers.get('X-Faros-Resource-Busy')==='1')){
                requestState(postForm?'Permintaan masih menunggu. Pilihan belum dikirim ulang; tunggu lalu terapkan kembali.':'Permintaan masih menunggu. Tunggu beberapa saat lalu klik Coba lagi.',!postForm);
                $('[data-request-status]')?.setAttribute('role','alert');
                return;
            }
            // Finish the serialized server request, but never replace the page with a superseded selection.
            if (pendingNavigation?.url === destination.href) pendingNavigation = null;
            if (pendingNavigation) return;
            if (!response.ok && ![403,404,429,500,503].includes(response.status)) throw new Error('HTTP ' + response.status);
            const markup = await response.text();
            if (pendingNavigation) return;
            const page = new DOMParser().parseFromString(markup, 'text/html');
            const next = page.querySelector('#premium-shell');
            if (!next) { location.assign(response.url); return; }
            const position = historyScroll || (sameWorkspace(new URL(response.url)) && !destination.hash ? previousPosition : null);
            if (push) history.replaceState({...history.state, farosScroll: previousPosition}, '', location.href);
            const patch = panelRead && response.ok && isBankPanelRead(new URL(response.url)) ? bankPanelPatch(next) : null;
            if (patch) {
                await replaceBankPanels(patch, new URL(response.url));
                document.title = page.title;
                if (push) history.pushState({}, '', response.url);
                displayedUrl = new URL(response.url);
                shell.dispatchEvent(new Event('faros:bank-panels-updated'));
                panelHeading = $('#wb-detail-title');
                panelHeading.tabIndex = -1;
                await restoreScroll(position);
                return;
            }
            // DOMParser leaves the early sidebar script inert; retain its state before insertion.
            next.classList.toggle('v3-collapsed', shell.classList.contains('v3-collapsed'));
            next.setAttribute('aria-busy', 'true');
            const styled = waitForStyles(next);
            shell.replaceWith(next);
            document.title = page.title;
            if (push) window.history.pushState({}, '', response.url);
            displayedUrl = new URL(response.url);
            await Promise.all([initialize(), styled]);
            $('#main-content').focus({ preventScroll: true });
            await restoreScroll(position);
            if (refreshed) toast('Data FAROS berhasil dimuat ulang.');
        } catch (error) {
            if (pendingNavigation) return;
            if(postForm && !privateSearch){location.assign('/context');return;}
            requestState('Tampilan gagal dimuat. Data sebelumnya tetap ditampilkan; silakan coba lagi.', true);
            $('[data-request-status]').setAttribute('role', 'alert');
        } finally {
            window.clearTimeout(waitNotice);
            if(postForm && postForm.isConnected){postForm.querySelector('button').disabled=false;postForm.querySelector('button').textContent=submitLabel;$('#main-content').inert=false;}
            $('.wb-detail-loading')?.remove();
            if (panelRead && $('.wb-detail')) {
                $('.wb-detail').inert = false;
                $('.wb-detail').removeAttribute('aria-busy');
            }
            panelHeading?.focus({preventScroll: true});
            $('#premium-shell')?.classList.remove('premium-shell-loading', 'premium-bank-selecting');
            $('#premium-shell')?.removeAttribute('aria-busy');
            document.querySelectorAll('[data-refresh-preview]').forEach((button) => { button.disabled = false; });
            navigating = false;
            navigationController = null;
            navigationWrites = false;
            navigationScroll = null;
            if (pendingNavigation) {
                const next = pendingNavigation;
                pendingNavigation = null;
                void navigate(next.url, next.push, next.refreshed, null, next.historyScroll);
            }
        }
    }

    document.addEventListener('faros:source-change',event=>navigate(event.detail.form.action,true,false,event.detail.form));
    document.addEventListener('faros:session-expired', openLogin);

    function initialize() {
        const control = $('[data-control-v3]');
        if (control) {
            return import(control.dataset.controlModule).then(({ mount }) => {
                if (control.isConnected) return mount(control);
            }).catch(() => {
                if (control.isConnected) { retryUrl = location.href; requestState('Komponen Otorisasi & Audit gagal dimuat. Coba lagi.', true); }
            });
        }
    }

    document.addEventListener('click', (event) => {
        const target = event.target.closest('button,a,input');
        if (!target) return;
        if (target.matches('[data-dismiss-toast]')) { $('[data-preview-toast]').hidden = true; return; }
        $('[data-preview-toast]').hidden = true;
        const link = target.closest('a[data-premium-nav]');
        if (link && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey && event.button === 0) { event.preventDefault(); navigate(link.href); return; }
        if (target.matches('[data-alerts-toggle]')) {
            const notice = $('[data-preview-notice]'); notice.hidden = !notice.hidden;
            target.setAttribute('aria-expanded', String(!notice.hidden));
        }
        if (target.matches('[data-refresh-preview]')) navigate(location.href, false, true);
        if (target.matches('[data-retry-preview]') && retryUrl) navigate(retryUrl, true, true);
    });

    document.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.closest('#main-content')) return;
        const destination = new URL(form.action, location.href);
        if (form.method.toLowerCase() === 'post' && form.matches('.ar-filters form[role="search"]')) {
            event.preventDefault();
            void navigate(destination.href, true, false, form);
            return;
        }
        if (form.method.toLowerCase() !== 'get' || form.hasAttribute('data-pending-form') || !sameWorkspace(destination)) return;
        destination.search = '';
        for (const [key, value] of new FormData(form)) destination.searchParams.append(key, value);
        if (event.submitter?.name) destination.searchParams.append(event.submitter.name, event.submitter.value);
        event.preventDefault();
        void navigate(destination.href);
    });

    window.addEventListener('pagehide', () => {
        if (!location.pathname.startsWith('/workspace/')) return;
        try { sessionStorage.setItem(scrollStorageKey, JSON.stringify(captureScroll())); } catch {}
    });
    window.addEventListener('popstate', event => {
        if ($('#premium-shell')) navigate(location.href, false, false, null, event.state?.farosScroll);
    });
    const initialized = initialize();
    window.addEventListener('pageshow', async () => {
        let position;
        try {
            position = JSON.parse(sessionStorage.getItem(scrollStorageKey));
            sessionStorage.removeItem(scrollStorageKey);
        } catch { return; }
        if (!position || Date.now() - position.at > 30000) return;
        await initialized;
        await restoreScroll(position);
    }, {once: true});
})();
