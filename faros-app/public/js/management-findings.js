export function mountManagementFindings(root) {
    for (const select of root.querySelectorAll('[data-management-category]')) {
        if (select.dataset.mounted) continue;
        select.dataset.mounted = 'true';
        select.addEventListener('change', () => select.form.requestSubmit());
    }
}
