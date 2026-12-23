@props(['label', 'prefix' => 'Periode'])
<x-ui.icon name="calendar" :size="18" class="v3-period-calendar" />
<span class="v3-period-copy"><span data-date-filter-prefix>{{ $prefix }}</span><strong data-date-filter-label>{{ $label }}</strong></span>
<x-ui.icon name="down" :size="12" class="v3-period-chevron" />
