(() => {
    'use strict';

    const columnCount = (row) => Array.from(row.cells).reduce((count, cell) => count + cell.colSpan, 0);
    const headerRow = (table) => table.tHead?.rows[table.tHead.rows.length - 1];
    const observed = new WeakSet();
    const headerControl = 'a[href], button, input:not([type="hidden"]), select, summary';

    function labelRows(table, heading) {
        const labels = Array.from(heading.cells).flatMap((cell) => {
            const label = cell.getAttribute('aria-label') || cell.textContent.trim();
            return Array(cell.colSpan).fill(label);
        });
        const headings = table.tHead;
        headings.toggleAttribute('data-table-controls', Boolean(headings.querySelector(headerControl)));
        table.setAttribute('role', table.getAttribute('role') || 'table');
        for (const row of table.rows) {
            row.setAttribute('role', 'row');
            row.parentElement.setAttribute('role', 'rowgroup');
            let column = 0;
            for (const cell of row.cells) {
                const inHeader = row.parentElement === headings;
                cell.setAttribute('role', cell.tagName === 'TD' ? 'cell' : (inHeader ? 'columnheader' : 'rowheader'));
                if (inHeader) {
                    cell.toggleAttribute('data-table-heading-control', Boolean(cell.querySelector(headerControl)));
                } else {
                    const fullRow = cell.colSpan > 1 && cell.colSpan >= labels.length;
                    cell.toggleAttribute('data-table-full-row', fullRow);
                    const value = fullRow ? '' : labels[column];
                    let label = cell.querySelector(':scope > .responsive-cell-label');
                    if (value && !label) {
                        label = document.createElement('span');
                        label.className = 'responsive-cell-label';
                        label.setAttribute('aria-hidden', 'true');
                        cell.prepend(label);
                    }
                    if (label) label.textContent = value || '';
                }
                column += cell.colSpan;
            }
        }
    }

    function fit(table) {
        const heading = headerRow(table);
        if (!heading || !table.clientWidth) return;
        const authoredWidth = parseFloat(getComputedStyle(table).getPropertyValue('--responsive-table-min-width'));
        const minWidth = authoredWidth || Math.max(270, columnCount(heading) * 64);
        const compact = table.clientWidth < minWidth;
        if (compact && !table.hasAttribute('data-table-stacked')) labelRows(table, heading);
        table.toggleAttribute('data-table-stacked', compact);
    }

    const observer = new ResizeObserver((entries) => {
        for (const { target } of entries) fit(target);
    });

    function observe(table) {
        if (!table.closest('#premium-shell') || table.matches('[data-table-scroll], [data-table-single-line]') || observed.has(table)) return;
        observed.add(table);
        fit(table);
        observer.observe(table);
    }

    function tablesIn(node, visit) {
        if (node instanceof HTMLTableElement) visit(node);
        node.querySelectorAll?.('table').forEach(visit);
    }

    const mutations = new MutationObserver((records) => {
        const changed = new Set();
        for (const { target, addedNodes, removedNodes } of records) {
            for (const node of removedNodes) tablesIn(node, (table) => {
                if (table.isConnected) return;
                observer.unobserve(table);
                observed.delete(table);
            });
            for (const node of addedNodes) {
                tablesIn(node, observe);
                if (node instanceof Element && node.matches('tr, td, th, thead, tbody, tfoot')) {
                    const table = target.closest?.('table');
                    if (observed.has(table)) changed.add(table);
                }
            }
        }
        for (const table of changed) {
            const heading = headerRow(table);
            if (!heading) continue;
            if (table.hasAttribute('data-table-stacked')) labelRows(table, heading);
            fit(table);
        }
    });

    document.querySelectorAll('#premium-shell table').forEach(observe);
    // Module requests can replace the shell or append rows in an open table.
    mutations.observe(document.body, { childList: true, subtree: true });
})();
