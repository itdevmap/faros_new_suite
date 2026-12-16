(() => {
    const button = document.querySelector('[data-database-retry]');
    button?.addEventListener('click', () => {
        button.disabled = true;
        button.textContent = 'Memuat ulang…';
        location.reload();
    });
})();
