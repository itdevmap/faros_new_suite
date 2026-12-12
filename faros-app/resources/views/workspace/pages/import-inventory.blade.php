@extends('layouts.dashboard-v3')
@section('title','Inventaris Baris Rekening Koran')
@section('content')
<div data-canonical-page="statements-inventory" data-page-contract="faros.inventory.v2.1">
<section class="v3-page-header"><div class="v3-heading-copy"><h1>Inventaris Baris Rekening Koran</h1><x-ui.workspace-heading-info><p>Setiap record tetap terlacak. Accepted belum berarti disetujui atau matched.</p></x-ui.workspace-heading-info></div></section>
<p><a class="control-link" data-premium-nav href="{{ route('workspace.show',['module'=>'statements','mode'=>'operational','tab'=>'Riwayat','import_id'=>$source->id,'environment'=>$environment]) }}">Kembali ke sumber & riwayat</a></p>
<x-ui.operational-kpis :items="[
 ['title'=>'Teridentifikasi','value'=>$counts['identified'],'icon'=>'statement','note'=>'Record transaksi pada percobaan ini'],
 ['title'=>'Accepted','value'=>$counts['accepted'],'icon'=>'check','note'=>'Lolos normalisasi; approval terpisah'],
 ['title'=>'Rejected','value'=>$counts['rejected'],'icon'=>'alert','tone'=>'amber','note'=>'Kesalahan data tetap tersimpan'],
 ['title'=>'Duplicate / Unresolved','value'=>$counts['duplicate'].' / '.$counts['unresolved'],'icon'=>'search','note'=>'Tidak dihapus atau dipaksa bernilai nol']
]"/>
<p class="control-feedback" role="status">{{ $counts['identified'] }} = {{ $counts['accepted'] }} Accepted + {{ $counts['rejected'] }} Rejected + {{ $counts['duplicate'] }} Duplicate + {{ $counts['unresolved'] }} Unresolved. Total record sumber {{ $counts['source_records'] }}, termasuk header/konteks/baris kosong. Record CSV multiline memiliki nomor record dan rentang baris fisik tersendiri.</p>
@if($counts['rejected'] || $counts['unresolved'] || $counts['duplicate'])<p class="control-feedback error" role="alert">Inventaris lengkap tidak berarti sumber valid. Selesaikan kesalahan sumber dan review sebelum approval keuangan.</p>@endif
<form method="get" class="control-filter"><label>Status record<select name="disposition"><option value="">Semua</option>@foreach(['ACCEPTED','REJECTED','DUPLICATE','UNRESOLVED','NON_TRANSACTION'] as $state)<option @selected(request('disposition')===$state)>{{ $state }}</option>@endforeach</select></label><button class="control-button">Terapkan</button></form>
<x-ui.card title="Jejak record sumber" icon="statement"><div class="control-scroll"><table><thead><tr><th>Record / baris fisik</th><th>Jenis / status</th><th>Alasan</th><th>Bukti sumber</th></tr></thead><tbody>
@forelse($rows as $row)<tr><td>{{ $row->source_row }}<small>{{ $row->line_start??'—' }}–{{ $row->line_end??'—' }}</small></td><td>{{ $row->record_kind }}<small>{{ $row->disposition }}</small></td><td>{{ $row->reason_code??'—' }}</td><td><details><summary>Lihat record privat</summary><pre class="ops-source-text">{{ json_encode($row->payload['raw_cells'], JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT) }}</pre>@if($row->payload['normalized'])<p>{{ implode(', ',$row->payload['normalized']['errors']??[]) }}</p>@endif</details></td></tr>@empty<tr><td colspan="4">Tidak ada record untuk filter ini.</td></tr>@endforelse
</tbody></table></div><div class="control-pagination">{{ $rows->links() }}</div></x-ui.card>
</div>
@endsection
