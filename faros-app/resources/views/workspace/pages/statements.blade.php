@extends('layouts.dashboard-v3')
@section('title', $definition['tab_labels'][$tab] ?? $definition['label'])
@section('content')
<div data-canonical-page="statements" data-page-contract="faros.statements.v3.1">
<section class="v3-page-header ops-heading">
    <span class="v3-page-symbol" aria-hidden="true"><x-ui.icon name="statement" :size="34"/></span>
    <div class="v3-heading-copy">
        <h1>{{ $definition['label'] }}</h1>
        <x-ui.workspace-heading-info>
            <p>Upload privat, Gmail OAuth, pemeriksaan dokumen dan jejak asal.</p>
            <span class="control-data-label">{{ $statementPage['label'] }} <span>· {{ $statementPage['note'] }}</span></span>
        </x-ui.workspace-heading-info>
    </div>
    <img class="v3-skyline" src="{{ asset('images/v3-skyline.svg') }}" alt="" aria-hidden="true">
    <button type="button" class="v3-refresh" data-refresh-preview aria-label="Muat ulang data operasional"><x-ui.icon name="sync" :size="18"/></button>
</section>
<x-ui.operational-kpis :items="[
 ['title'=>'Email Terhubung','value'=>($activeGmailCount ?? 0).' mailbox','icon'=>'statement','note'=>'Mailbox aktif dalam sumber terpilih'],
 ['title'=>'Berkas Masuk','value'=>$imports->total().' berkas','icon'=>'search','tone'=>'amber','note'=>'Total sesuai filter dan hak akses'],
 ['title'=>'Rekening Bank','value'=>(isset($accountPage)?$accountPage->total():$accounts->count()).' rekening','icon'=>'layers','note'=>'Rekening dalam sumber terpilih'],
 ['title'=>'Statement Approved','value'=>($selectedStatement?->status==='approved'?'Disetujui':($selectedStatement?'Belum disetujui':'Belum dipilih')),'icon'=>'check','note'=>'Status dokumen terpilih; bukan jumlah global']
]"/>
@include('workspace.pages.statement-tabs')
@if(session('status'))<p class="control-feedback" role="status">{{ session('status') }}</p>@endif
@if(session('control_error'))<p class="control-feedback error" role="alert">{{ session('control_error') }}</p>@endif
@if($errors->any())<div class="control-feedback error" role="alert">Belum disimpan.<ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

@if($tab !== 'Upload Manual')
    <p class="ops-note">Dokumen baru masuk karantina sampai scanner malware berhasil. Siap diparsing belum berarti disetujui atau matched dengan SAP.</p>
@endif
@if($tab==='Upload Manual')
@include('workspace.pages.statement-upload-form')
@elseif($tab==='Email Inbox')
@if($operational)
@include('workspace.pages.gmail-inbox-messages')
@include('workspace.pages.gmail-connections')
@endif
@include('workspace.pages.statement-inbox')
@elseif(in_array($tab,['PDF OCR Review','Spreadsheet Mapping','Review & Approval'],true))
@include('workspace.operations.statement-review')
@else
@include('workspace.operations.import-scan-history')
@endif
@if($fetchRuns->isNotEmpty())<x-ui.card title="Riwayat Pengambilan Gmail" icon="clock"><div class="control-scroll"><table><thead><tr><th>Run</th><th>Periode</th><th>Hasil</th><th>Dokumen Baru</th></tr></thead><tbody>@foreach($fetchRuns as $run)<tr @if(in_array($run->status,['queued','running'])) data-ops-job="{{ route('gmail.status',$run->id) }}" @endif><td>{{ substr($run->id,0,8) }}</td><td>{{ $run->period_start }} — {{ $run->period_end }}</td><td><span data-ops-status>{{ \App\Support\OperationMessage::status($run->status) }}</span><small data-ops-progress>{{ $run->processed_count }} pesan diperiksa</small><small data-ops-error data-error-code="{{ $run->error_code }}">{{ \App\Support\OperationMessage::forCode($run->error_code) }}</small></td><td>{{ $run->imported_count }}</td></tr>@endforeach</tbody></table></div></x-ui.card>@endif
<p role="status" data-ops-poll-state class="control-caption"></p>
</div>
@endsection
