<x-ui.card title="Periksa Akses Efektif Pengguna" icon="shield">
<form method="get" class="control-filter"><input type="hidden" name="tab" value="Pengguna"><label>Pengguna<select name="user_id"><option value="">Pilih akun untuk diperiksa</option>@foreach($users as $candidate)<option value="{{ $candidate->id }}" @selected(($filters['user_id']??'')==$candidate->id)>#{{ $candidate->id }} · {{ $candidate->name }}</option>@endforeach</select></label><button class="control-button">Periksa Akses</button></form>
<p class="control-caption">Role saja belum cukup. User memerlukan permission laporan, dependency modul, dan Company Access aktif. Admin konfigurasi tidak otomatis membaca atau menyetujui transaksi.</p>
@if($inspectedUser)
@php($effectiveCodes=app(\App\Services\AccessControl::class)->permissionCodes($inspectedUser))
<h3>{{ $inspectedUser->name }} · {{ $inspectedUser->is_active?'Aktif':'Nonaktif' }}</h3><div class="control-scroll"><table><thead><tr><th>Laporan</th><th>Scope aktif</th><th>Yang perlu dilengkapi</th></tr></thead><tbody>
@foreach(\App\Services\Reporting\ReportRegistry::KINDS as $reportKind=>$label)@php($allowedIds=app(\App\Services\Reporting\ReportRegistry::class)->companyIds($inspectedUser,$reportKind))@php($missing=array_diff(app(\App\Services\Reporting\ReportRegistry::class)->rights($reportKind),$effectiveCodes))<tr><th>{{ $label }}</th><td>{{ count($allowedIds) }} perusahaan</td><td>{{ $missing?implode(', ',$missing):($allowedIds?'Akses baca lengkap pada scope ini.':'Periksa Company Access dan perusahaan aktif.') }}</td></tr>@endforeach
</tbody></table></div><p class="control-caption">Berikan grant hanya kepada akun/perusahaan yang berwenang. Setiap penambahan hak diri sendiri harus dilakukan Admin independen. Tidak ada tombol bypass.</p>
@endif
</x-ui.card>
