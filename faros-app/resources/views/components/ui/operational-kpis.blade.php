@props(['items'])
<section class="v3-kpis visual-kpis" aria-label="Ringkasan data operasional" data-operational-kpis>
    @foreach($items as $item)
        <x-ui.kpi-card :title="$item['title']" :value="$item['value'] ?? 'Belum tersedia'" :icon="$item['icon'] ?? 'chart'" :tone="$item['tone'] ?? 'green'" :note="$item['note']" badge="FAROS"/>
    @endforeach
</section>
