// Presentation only: the original date inputs and form submission remain authoritative.
const pairs = [
    ['period_start', 'period_end', 'Periode'], ['period_start', 'cutoff', 'Periode'],
    ['date_from', 'date_to', 'Periode'], ['from', 'to', 'Periode'],
    ['payment_from', 'payment_to', 'Tanggal pembayaran'], ['due_from', 'due_to', 'Jatuh tempo'],
    ['actual_from', 'actual_to', 'Periode realisasi'],
];
let sequence = 0;

const parseDate = value => /^\d{4}-\d{2}-\d{2}$/.test(value || '') ? new Date(value + 'T12:00:00Z') : null;
const dateLabel = (value, year = true) => {
    const date = parseDate(value);
    return date && !Number.isNaN(date.valueOf())
        ? new Intl.DateTimeFormat('id-ID', {day: 'numeric', month: 'short', ...(year ? {year: 'numeric'} : {}), timeZone: 'UTC'}).format(date)
        : '';
};

export function periodLabel(from, to, mode = 'range') {
    const date = parseDate(from);
    if (mode === 'month' && date && !Number.isNaN(date.valueOf())) {
        return new Intl.DateTimeFormat('id-ID', {month: 'long', year: 'numeric', timeZone: 'UTC'}).format(date);
    }
    if (from && from === to) return dateLabel(from);
    if (from && to) return dateLabel(from, from.slice(0, 4) !== to.slice(0, 4)) + ' – ' + dateLabel(to);
    if (from) return 'Sejak ' + dateLabel(from);
    if (to) return 'Sampai ' + dateLabel(to);
    return 'Semua tanggal';
}

export function monthRange(month, fromInput, toInput) {
    if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(month) || Number(month.slice(0, 4)) < 1) return null;
    const last = new Date(0);
    last.setUTCFullYear(Number(month.slice(0, 4)), Number(month.slice(5)), 0);
    let from = month + '-01', to = last.toISOString().slice(0, 10);
    if (fromInput?.min && from < fromInput.min) from = fromInput.min;
    if (fromInput?.max && from > fromInput.max) from = fromInput.max;
    if (toInput?.min && to < toInput.min) to = toInput.min;
    if (toInput?.max && to > toInput.max) to = toInput.max;
    return from <= to && from.startsWith(month) && to.startsWith(month) ? [from, to] : null;
}

function fieldLabel(input, fallback) {
    const existing = input.closest('label');
    if (existing) return existing;
    const label = document.createElement('label');
    label.append(document.createTextNode(fallback), input);
    return label;
}

function enhance(form, inputs, prefix, template) {
    const existing = form.matches('[data-dashboard-period-filter]') ? form.closest('.v3-workspace-period') : null;
    const fragment = template.content.firstElementChild.cloneNode(true);
    const picker = existing || fragment;
    const panel = existing ? form : fragment.querySelector('[data-date-filter-panel]');
    const summary = picker.querySelector('summary');
    if (existing) summary.replaceChildren(...[...fragment.querySelector('summary').childNodes].map(node => node.cloneNode(true)));
    const sourcePanel = fragment.querySelector('[data-date-filter-panel]');
    const range = sourcePanel.querySelector('[data-period-range]');
    const modes = sourcePanel.querySelector('[data-period-modes]');
    const monthBox = sourcePanel.querySelector('.v3-period-month');
    const month = sourcePanel.querySelector('[data-period-month]');
    const from = inputs[0], until = inputs[1];
    const id = 'faros-period-filter-' + (++sequence);
    const originalParent = from.closest('.ar-date-filter,.v3-period-range');
    const anchor = originalParent && inputs.every(input => originalParent.contains(input))
        ? originalParent : (from.closest('label') || from);
    const marker = document.createComment('period filter');
    anchor.before(marker);
    const submitter = [...form.querySelectorAll('button:not([type]),button[type="submit"],input[type="submit"]')]
        .find(button => !button.formNoValidate && !button.closest('[data-date-filter]'));
    range.querySelector('[data-period-from]').closest('label').replaceWith(fieldLabel(from, until ? 'Dari' : prefix));
    const untilPlaceholder = range.querySelector('[data-period-until]').closest('label');
    if (until) untilPlaceholder.replaceWith(fieldLabel(until, 'Sampai'));
    else {
        untilPlaceholder.remove();
        modes.remove(); monthBox.remove();
        range.classList.add('v3-period-single');
    }
    if (existing) {
        marker.replaceWith(modes, monthBox, range);
        picker.dataset.dateFilter = '';
    } else marker.replaceWith(picker);
    if (originalParent && !originalParent.querySelector('input,select,textarea,button,details')) originalParent.remove();
    panel.dataset.dateFilterPanel = '';
    panel.id ||= id;
    panel.setAttribute('role', 'group');
    panel.setAttribute('aria-label', prefix);
    summary.setAttribute('aria-controls', panel.id);
    // UI-only controls must not add parameters to the existing GET contract.
    for (const input of [month, ...modes.querySelectorAll('input')]) {
        input.setAttribute('form', id + '-ui');
        if (input.type === 'radio') input.name = id + '-mode';
    }
    const limits = [from.max, until?.max].filter(Boolean).sort();
    const minimums = [from.min, until?.min].filter(Boolean).sort();
    if (limits.length) month.max = limits[0].slice(0, 7);
    if (minimums.length) month.min = minimums.at(-1).slice(0, 7);
    const today = new Intl.DateTimeFormat('en-CA', {year: 'numeric', month: '2-digit', timeZone: 'Asia/Jakarta'}).formatToParts(new Date());
    month.value = (from.value || until?.value || limits[0] || today.find(p => p.type === 'year').value + '-' + today.find(p => p.type === 'month').value).slice(0, 7);
    const initial = until && monthRange(month.value, from, until);
    let mode = initial && initial[0] === from.value && initial[1] === until.value ? 'month' : 'range';
    const syncMode = () => {
        panel.dataset.periodMode = mode;
        modes.querySelectorAll('input').forEach(input => { input.checked = input.value === mode; });
        month.disabled = !until || mode !== 'month';
    };
    const syncLabel = () => {
        const label = until ? periodLabel(from.value, until.value, mode) : dateLabel(from.value) || 'Semua tanggal';
        const target = summary.querySelector('[data-date-filter-label],strong');
        if (target) target.textContent = label;
        const prefixElement = summary.querySelector('[data-date-filter-prefix]');
        if (prefixElement) prefixElement.textContent = prefix;
        summary.title = prefix + ' ' + label;
        summary.setAttribute('aria-label', 'Ubah ' + prefix.toLowerCase() + ': ' + label);
    };
    const syncMonth = () => {
        if (!until || mode !== 'month') return true;
        const dates = monthRange(month.value, from, until);
        month.setCustomValidity(dates ? '' : 'Bulan ini di luar batas tanggal filter.');
        if (!dates || !month.checkValidity()) return false;
        [from.value, until.value] = dates;
        return true;
    };
    modes.addEventListener('change', event => {
        mode = event.target.value;
        syncMode();
        if (mode === 'month') syncMonth();
        syncLabel();
    });
    month.addEventListener('change', () => { syncMonth(); syncLabel(); });
    inputs.forEach(input => {
        input.dataset.dateFilterField = 'true';
        input.addEventListener('change', () => {
            mode = 'range'; syncMode(); syncLabel();
        });
        input.addEventListener('invalid', () => {
            picker.open = true;
            if (panel.hasAttribute('popover') && !panel.matches(':popover-open')) panel.showPopover();
            requestAnimationFrame(() => {
                const firstInvalid = [...form.elements].find(field => field.willValidate && field.matches(':invalid'));
                if (picker.open && firstInvalid === input) input.focus({preventScroll: true});
            });
        });
    });
    panel.querySelector('[data-date-filter-apply]')?.addEventListener('click', () => {
        if (!syncMonth()) { month.reportValidity(); return; }
        syncLabel();
        if (form.reportValidity()) {
            picker.open = false;
            form.requestSubmit(submitter);
        }
    });
    form.addEventListener('submit', event => {
        if (!event.submitter?.formNoValidate && !syncMonth()) {
            event.preventDefault(); event.stopImmediatePropagation();
            picker.open = true; month.reportValidity();
        }
    }, true);
    form.addEventListener('reset', () => {
        queueMicrotask(() => { mode = 'range'; syncMode(); syncLabel(); });
    });
    if (typeof panel.showPopover === 'function') {
        panel.setAttribute('popover', 'manual');
        let cleanup;
        picker.addEventListener('toggle', () => {
            summary.setAttribute('aria-expanded', String(picker.open));
            if (picker.open) {
                form.querySelectorAll('[data-date-filter][open]').forEach(other => { if (other !== picker) other.open = false; });
                if (!panel.matches(':popover-open')) panel.showPopover();
                cleanup?.abort(); cleanup = new AbortController();
                const position = () => {
                    if (!picker.isConnected || !picker.open) { cleanup?.abort(); return; }
                    const anchorBox = summary.getBoundingClientRect(), box = panel.getBoundingClientRect();
                    panel.style.left = Math.max(10, Math.min(anchorBox.left, document.documentElement.clientWidth - box.width - 10)) + 'px';
                    panel.style.top = Math.max(10, Math.min(anchorBox.bottom + 6, innerHeight - box.height - 10)) + 'px';
                };
                position();
                const resize = new ResizeObserver(position);
                resize.observe(panel);
                cleanup.signal.addEventListener('abort', () => resize.disconnect(), {once: true});
                addEventListener('scroll', position, {capture: true, signal: cleanup.signal});
                addEventListener('resize', () => { picker.open = false; }, {signal: cleanup.signal, once: true});
            } else {
                if (panel.matches(':popover-open')) panel.hidePopover();
                cleanup?.abort();
            }
        });
        panel.addEventListener('toggle', event => { if (event.newState === 'closed') { picker.open = false; cleanup?.abort(); } });
    } else {
        panel.dataset.periodInline = 'true';
    }
    syncMode(); syncLabel();
}

export function mountDateFilters(root) {
    const template = root.querySelector('[data-date-filter-template]');
    if (!template) return;
    if (!root.dataset.dateFiltersMounted) {
        root.dataset.dateFiltersMounted = 'true';
        root.addEventListener('click', event => {
            if (event.target.closest('[data-page-period]')) return;
            root.querySelectorAll('[data-date-filter][open]').forEach(picker => {
                if (!picker.contains(event.target)) picker.open = false;
            });
        });
        root.addEventListener('keydown', event => {
            if (event.key !== 'Escape') return;
            const picker = root.querySelector('[data-date-filter][open]');
            if (!picker) return;
            event.preventDefault(); event.stopImmediatePropagation();
            picker.open = false; picker.querySelector('summary').focus();
        });
    }
    for (const form of root.querySelectorAll('form')) {
        if (form.method.toLowerCase() !== 'get') continue;
        const fields = [...form.querySelectorAll('input[type="date"]')].filter(input =>
            input.form === form && !input.closest('[data-date-filter],[data-workspace-period]'));
        for (const [fromName, untilName, label] of pairs) {
            const from = fields.find(input => input.name === fromName && !input.dataset.dateFilterField);
            const until = fields.find(input => input.name === untilName && !input.dataset.dateFilterField);
            if (from && until) enhance(form, [from, until], label, template);
        }
        for (const field of fields.filter(input => !input.dataset.dateFilterField)) {
            const label = field.closest('label')?.textContent.trim() || field.getAttribute('aria-label') || 'Tanggal';
            enhance(form, [field], label, template);
        }
    }
}
