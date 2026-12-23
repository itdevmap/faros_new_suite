<script data-sidebar-state>
    try {
        document.currentScript.parentElement.classList.toggle('v3-collapsed',
            sessionStorage.getItem('faros.workspace.sidebarCollapsed') === 'true');
    } catch {
        // Storage may be disabled; the default expanded desktop layout stays usable.
    }
</script>
