<div class="canonical-toolbar" data-canonical-toolbar>
<nav aria-label="Breadcrumb"><a href="{{ route('dashboard') }}" data-premium-nav>FAROS</a><span aria-hidden="true">/</span><span>{{ $workspaceLabel ?? ($isReportCenter?'Laporan':(config('faros.modules.'.$layoutModule.'.label')??'Dashboard')) }}</span>@if(isset($tab))<span aria-hidden="true">/</span><span>{{ $definition['tab_labels'][$tab] ?? $tab }}</span>@endif</nav>
@unless(($hidePagePeriod ?? false) || (($isFinanceDashboard ?? false) && isset($dashboardPage)))
<button type="button" data-page-period aria-describedby="canonical-period-note">Periode{{ isset($input['cutoff'])?' · '.$input['cutoff']:(isset($cutoff)?' · '.$cutoff:' halaman') }}</button><span id="canonical-period-note" data-period-note hidden>Halaman ini mengikuti filter dan tanggal dokumen. Tidak ada perubahan periode global otomatis.</span>
@endunless
<details><summary>Cari menu</summary><div class="canonical-menu-panel"><label>Cari navigasi<input type="search" data-menu-search placeholder="Contoh: bank, laporan" autocomplete="off"></label>@foreach($navigationGroups as $group)@foreach($group['links'] as $link)<a href="{{ $link['url'] }}" data-menu-result data-premium-nav>{{ $link['label'] }}</a> @endforeach @endforeach<p hidden data-menu-empty role="status">Menu tidak ditemukan.</p></div></details>
</div>
