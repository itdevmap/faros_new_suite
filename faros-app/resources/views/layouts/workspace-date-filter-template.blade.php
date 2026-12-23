<template data-date-filter-template>
    <details class="v3-workspace-period v3-local-period" data-date-filter>
        <summary class="v3-period-trigger" aria-label="Ubah periode">
            <x-ui.period-trigger-content label="Semua tanggal" />
        </summary>
        <div class="v3-period-popover" data-date-filter-panel>
            <x-ui.period-fields :mode-name="null" :month-name="null" :from-name="null" :until-name="null"/>
            <div class="control-actions">
                <button type="button" class="control-button control-primary v3-period-submit" data-date-filter-apply>Terapkan</button>
            </div>
        </div>
    </details>
</template>
