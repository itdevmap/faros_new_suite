export function mount(root) {
    const picker = root.querySelector('[data-global-source]');
    if (!picker) return;
    if (picker.dataset.mounted) return;
    picker.dataset.mounted = 'true';
    const company = picker.elements.context_company_id, source = picker.elements.source_choice;
    function filterSources() {
        [...source.options].forEach(option => {
            option.disabled = option.hidden = !!option.dataset.company && !!company.value && option.dataset.company !== company.value;
        });
        if (source.selectedOptions[0]?.disabled) source.value = 'faros:Testing';
    }
    company.addEventListener('change', filterSources);
    source.addEventListener('change', () => {
        const option = source.selectedOptions[0];
        if (option?.dataset.company) company.value = option.dataset.company;
        if (source.value === 'preview') company.value = '';
        filterSources();
    });
    picker.addEventListener('submit', event => {
        event.preventDefault();
        root.dispatchEvent(new CustomEvent('faros:source-change', {bubbles:true,detail:{form:picker}}));
    });
    filterSources();
    const context = picker.dataset;
    if (!context.sourceRevision) return;
    root.addEventListener('submit', event => {
        const form = event.target;
        if (form === picker || form.method.toLowerCase() !== 'post') return;
        let token = form.querySelector('[name=_source_revision]');
        if (!token) { token = document.createElement('input'); token.type = 'hidden'; token.name = '_source_revision'; form.append(token); }
        token.value = context.sourceRevision;
    }, true);
    if (context.sourceMode !== 'operational') return;
    // Keep existing module forms functional, but their namespace follows the global picker.
    root.querySelectorAll('form').forEach(form => {
        // This GET picker inspects authorized SAP configuration; it does not apply
        // an operational source. Preserve its explicit choice and native interaction.
        if (form === picker || form.matches('form.sap-source-picker[method="get"]')) return;
        const fixed = {environment: context.sourceEnvironment};
        if (context.sourceCompany) Object.assign(fixed, {company_id: context.sourceCompany, company: context.sourceCompany});
        if (context.sourceId) Object.assign(fixed, {source_id: context.sourceId, sap_data_source_id: context.sourceId});
        for (const [name, value] of Object.entries(fixed)) {
            const input = form.querySelector('[name="' + name + '"]');
            if (!input) continue;
            input.value = value;
            if (input.tagName === 'SELECT' && name !== 'company') {
                input.inert = true;
                input.setAttribute('aria-readonly', 'true');
                input.title = 'Mengikuti Sumber Global. Ubah melalui pilihan di bagian atas.';
            }

        }
        if (context.sourceCompany) form.querySelectorAll('[name="company_ids[]"]').forEach(input => {
            if (input.type === 'checkbox') input.checked = input.value === context.sourceCompany;
            if (input.tagName === 'SELECT') [...input.options].forEach(option => { option.selected = option.value === context.sourceCompany; });
            input.inert = true;
            input.setAttribute('aria-readonly', 'true');
        });
    });
}
