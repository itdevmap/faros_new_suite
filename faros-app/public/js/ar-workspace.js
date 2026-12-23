/** Refresh published analysis and check unresolved DP references for the selected invoice. */
const starts = new Map();
const lookups = new Map();
const mountedLookups = new WeakSet();

function normalizePartnerName(value) {
    return value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().trim();
}

function mountPartnerFilter(filter) {
    const select = filter.querySelector('select');
    if (select.hidden || select.options.length < 2) return;

    const input = filter.querySelector('input');
    const popup = filter.querySelector('[data-ar-partner-dropdown]');
    const list = popup.querySelector('[role="listbox"]');
    const empty = popup.querySelector('[data-ar-partner-empty]');
    const status = filter.querySelector('[data-ar-partner-status]');
    const options = Array.from(select.options, option => ({
        value: option.value,
        label: option.text,
        searchable: normalizePartnerName(option.text),
    }));
    const [all, ...partners] = options;
    const collator = new Intl.Collator('id');
    partners.sort((a, b) => collator.compare(a.label, b.label));
    let results = [];
    let active = -1;

    function close() {
        popup.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    }

    function highlight(index) {
        list.children[active]?.setAttribute('aria-selected', 'false');
        active = index;
        const item = list.children[index];
        item.setAttribute('aria-selected', 'true');
        input.setAttribute('aria-activedescendant', item.id);
        item.scrollIntoView({block: 'nearest'});
    }

    function selectOption(option) {
        select.value = option.value;
        input.value = option.value ? option.label : '';
        input.setCustomValidity('');
        close();
    }

    const selected = () => options.find(option => option.value === select.value);
    const selectedText = () => select.value ? selected().label : '';

    function show(query) {
        const term = normalizePartnerName(query);
        const words = term.split(/\s+/);
        if (term === '') {
            results = [all, ...partners.slice(0, 7)];
        } else {
            const prefix = [];
            const other = [];
            for (const option of partners) {
                if (option.searchable.startsWith(term)) prefix.push(option);
                else if (words.every(word => option.searchable.includes(word))) other.push(option);
            }
            results = [...prefix, ...other].slice(0, 8);
        }
        list.replaceChildren(...results.map((option, index) => {
            const item = document.createElement('li');
            item.id = list.id + '-' + index;
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', 'false');
            item.dataset.index = index;
            item.textContent = option.label;
            return item;
        }));
        active = -1;
        input.removeAttribute('aria-activedescendant');
        empty.hidden = results.length !== 0;
        popup.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        status.textContent = results.length ? results.length + ' saran tersedia.' : empty.textContent;
    }

    input.addEventListener('focus', () => {
        const current = selectedText();
        if (input.value === current) input.select();
        show(input.value === current ? '' : input.value);
    });
    input.addEventListener('click', () => {
        if (popup.hidden) show(input.value === selectedText() ? '' : input.value);
    });
    input.addEventListener('blur', close);
    input.addEventListener('input', () => {
        if (input.value.trim() === '') {
            select.value = '';
            input.setCustomValidity('');
        } else {
            input.setCustomValidity('Pilih nama dari daftar saran.');
        }
        show(input.value);
    });
    list.addEventListener('mousedown', event => event.preventDefault());
    list.addEventListener('click', event => {
        const item = event.target.closest('[role="option"]');
        if (item) selectOption(results[Number(item.dataset.index)]);
    });
    input.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (event.key === 'Escape' && !popup.hidden) {
            event.preventDefault();
            event.stopPropagation();
            selectOption(selected());
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (popup.hidden) show(input.value);
            if (!results.length) return;
            const last = results.length - 1;
            highlight(event.key === 'ArrowDown' ? (active === last ? 0 : active + 1) : (active < 1 ? last : active - 1));
        } else if (event.key === 'Enter' && !popup.hidden) {
            event.preventDefault();
            if (active >= 0) selectOption(results[active]);
            else if (input.value === selectedText()) selectOption(selected());
            else if (results.length) selectOption(results[0]);
        }
    });
    selectOption(selected());
    select.hidden = true;
    input.hidden = false;
    filter.querySelector('label').htmlFor = input.id;
}

async function requestDownPayment(form) {
    const abort = new AbortController();
    const timer = setTimeout(() => abort.abort(), 10000);
    try {
        const response = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: {Accept: 'application/json'},
            credentials: 'same-origin',
            cache: 'no-store',
            signal: abort.signal,
        });
        if (response.status === 401 || response.headers.get('X-Faros-Session-Expired') === '1') {
            document.dispatchEvent(new Event('faros:session-expired'));
            throw new Error('Sesi login berakhir. Silakan masuk kembali.');
        }
        if (!response.ok) {
            if (response.status === 504) throw new Error('SAP belum menjawab dalam waktu pencarian.');
            if (response.status === 422) throw new Error((await response.json()).message);
            if (response.status === 429) throw new Error('Terlalu banyak pencarian. Coba lagi sebentar.');
            throw new Error('Pencarian belum bisa dijalankan. Muat ulang halaman dan periksa akses.');
        }
        return await response.json();
    } catch (error) {
        if (abort.signal.aborted) throw new Error('SAP belum menjawab dalam 10 detik.');
        throw error;
    } finally {
        clearTimeout(timer);
    }
}

function cachedDownPayment(form) {
    const now = Date.now();
    for (const [url, entry] of lookups) {
        if (entry.expiresAt <= now) lookups.delete(url);
    }
    const previous = lookups.get(form.action);
    if (previous) return previous.request;

    // Share an in-flight read if the user returns to the same invoice during navigation.
    const entry = {expiresAt: now + 60000, request: requestDownPayment(form)};
    lookups.set(form.action, entry);
    entry.request.catch(() => { entry.expiresAt = Date.now() + 10000; });
    return entry.request;
}

async function lookupDownPayment(form) {
    if (!form.isConnected) return;
    const status = form.querySelector('[data-dp-lookup-status]');
    const results = form.querySelector('[data-dp-lookup-results]');
    status.hidden = false;
    status.textContent = 'Mencari dokumen dan jurnal DP di SAP…';
    try {
        const data = await cachedDownPayment(form);
        if (!form.isConnected) return;
        status.textContent = data.documents.length
            ? 'Ditemukan di SAP ' + data.documents.length + ' dari ' + data.requested + ' dokumen DP. Status matching mengikuti bukti snapshot.'
            : 'Dokumen DP belum ditemukan pada sumber SAP invoice ini.';
        for (const item of data.documents) {
            const row = document.createElement('li');
            const journal = item.journal ? 'Jurnal #' + item.journal : 'Jurnal DP belum ditemukan';
            row.textContent = [item.type + ' #' + item.number, item.date, item.active ? 'Aktif' : 'Status aktif belum terbukti', 'Total ' + item.total, 'Dibayar saat cek ' + item.paid, journal].join(' · ');
            results.append(row);
        }
        results.hidden = !data.documents.length;
    } catch (error) {
        if (form.isConnected) status.textContent = error.message || 'Pencarian DP belum berhasil.';
    }
}

function mountDownPaymentLookups(root) {
    for (const form of root.querySelectorAll('[data-dp-lookup]')) {
        if (form.closest('dialog') && !form.closest('dialog').open) continue;
        if (mountedLookups.has(form)) continue;
        mountedLookups.add(form);
        setTimeout(() => lookupDownPayment(form), 200);
    }
}

export function mount(root) {
    const dialog = root.querySelector('[data-invoice-dialog]');
    if (dialog && !dialog.dataset.mounted) {
        dialog.dataset.mounted = 'true';
        const workspace = dialog.closest('[data-ar-workspace]');
        const templates = new Map(Array.from(workspace.querySelectorAll('[data-invoice-content]'),
            template => [template.dataset.invoiceContent, template]));
        const body = dialog.querySelector('[data-invoice-body]');
        let trigger = null;
        workspace.addEventListener('click', event => {
            const link = event.target.closest('a[data-invoice-open]');
            if (!link || event.defaultPrevented || event.button !== 0
                || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            const template = templates.get(link.dataset.invoiceOpen);
            if (!template) return; // Preserve the ordinary server link as a fallback.
            event.preventDefault();
            trigger = link;
            body.replaceChildren(template.content.cloneNode(true));
            history.replaceState(history.state, '', link.href);
            if (!dialog.open) dialog.showModal();
            dialog.scrollTop = 0;
            mountDownPaymentLookups(dialog);
        });
        dialog.querySelector('[data-invoice-close]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => {
            if (dialog.open || !dialog.isConnected) return;
            const url = new URL(location.href);
            const selected = url.searchParams.get('selected');
            url.searchParams.delete('selected');
            history.replaceState(history.state, '', url);
            if (selected) {
                const source = trigger ?? Array.from(workspace.querySelectorAll('[data-invoice-open]'))
                    .find(link => link.dataset.invoiceOpen === selected);
                source?.focus({preventScroll: true});
            }
            trigger = null;
        });
        if (dialog.hasAttribute('data-invoice-auto-open')) dialog.showModal();
    }
    root.querySelectorAll('[data-ar-partner-filter]').forEach(mountPartnerFilter);
    mountDownPaymentLookups(root);
    const pending = root.querySelector('[data-ar-analysis-pending]');
    if (!pending) return;
    const key = pending.dataset.arAnalysisPending;
    if (!starts.has(key)) starts.set(key, Date.now());
    const started = starts.get(key);
    const timer = setInterval(() => {
        if (!root.isConnected || Date.now() - started > 120000) { clearInterval(timer); return; }
        if (document.visibilityState !== 'visible' || root.querySelector('dialog[open],input:focus,textarea:focus,select:focus')) return;
        clearInterval(timer);
        const refresh = root.querySelector('[data-refresh-preview]');
        if (refresh) refresh.click();
    }, 10000);
}
