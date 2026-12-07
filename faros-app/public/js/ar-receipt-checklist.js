/* Selection lives in this page and same-scope GET links; never in browser storage. */
export function mount(root) {
    const area = root.querySelector('[data-ar-checklist]');
    if (!area || area.dataset.mounted) return;
    area.dataset.mounted = 'true';
    const selected = new Map(JSON.parse(area.querySelector('[data-ar-selection]').textContent).map(r => [r.result_id, r.amount]));
    const boxes = [...area.querySelectorAll('[data-ar-invoice]')];
    const all = area.querySelector('[data-ar-all]');
    const submit = area.querySelector('[data-ar-submit]');
    const button = area.querySelector('[data-ar-submit-button]');
    const allowed = !button.disabled;
    const units = value => { const [whole, fraction = ''] = value.split('.'); return BigInt(whole) * 10000n + BigInt(fraction.padEnd(4, '0')); };
    const format = value => { const s = value.toString().padStart(5, '0'); const tail = s.slice(-4).replace(/0+$/, ''); return s.slice(0, -4).replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (tail ? ',' + tail : ''); };
    function hidden(container, name, ids) {
        container.replaceChildren();
        ids.forEach(id => { const field = document.createElement('input'); field.type = 'hidden'; field.name = name; field.value = id; container.append(field); });
    }
    function sync() {
        boxes.forEach(box => { box.checked = selected.has(box.value); box.closest('tr').classList.toggle('ar-plan-selected', box.checked); });
        all.checked = boxes.length > 0 && boxes.every(box => box.checked);
        all.indeterminate = boxes.some(box => box.checked) && !all.checked;
        area.querySelector('[data-ar-count]').textContent = String(selected.size);
        area.querySelector('[data-ar-total]').textContent = format([...selected.values()].reduce((sum, amount) => sum + units(amount), 0n));
        button.disabled = !allowed || !selected.size || selected.size > 100;
        area.querySelector('[data-ar-limit]').hidden = selected.size <= 100;
        hidden(area.querySelector('[data-ar-hidden-selection]'), 'selected[]', [...selected.keys()].filter(id => !boxes.some(box => box.value === id)));
        hidden(area.querySelector('[data-ar-search-selection]'), 'ar_selected[]', [...selected.keys()]);
        area.querySelectorAll('[data-ar-pagination] a').forEach(link => {
            const url = new URL(link.href); url.searchParams.delete('ar_selected[]'); url.searchParams.delete('ar_selected');
            // PHP may have serialized existing arrays as bracketed numeric keys.
            [...url.searchParams.keys()].filter(key => /^ar_selected\[/.test(key)).forEach(key => url.searchParams.delete(key));
            selected.forEach((amount, id) => url.searchParams.append('ar_selected[]', id)); link.href = url.href;
        });
    }
    boxes.forEach(box => box.addEventListener('change', () => { if (box.checked) selected.set(box.value, box.dataset.amount); else selected.delete(box.value); sync(); }));
    all.addEventListener('change', () => { boxes.filter(box => !box.disabled).forEach(box => { if (all.checked) selected.set(box.value, box.dataset.amount); else selected.delete(box.value); }); sync(); });
    area.querySelector('[data-ar-clear]').addEventListener('click', () => { selected.clear(); sync(); });
    submit.addEventListener('submit', event => { if (!selected.size || selected.size > 100 || !allowed) event.preventDefault(); });
    sync();
}
