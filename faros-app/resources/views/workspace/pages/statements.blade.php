@extends('layouts.dashboard-v3')
@section('title', $definition['tab_labels'][$tab] ?? $definition['label'])
@section('content')
<div data-canonical-page="statements" data-page-contract="faros.statements.v3.1" data-statement-tab="{{ $tab }}" @if($tab === 'Email Inbox') data-statement-inbox @endif>
<section class="v3-page-header ops-heading">
    <span class="v3-page-symbol" aria-hidden="true"><x-ui.icon name="statement" :size="34"/></span>
    <div class="v3-heading-copy">
        <h1>{{ $definition['label'] }}</h1>
        <x-ui.workspace-heading-info>
            <p>Upload privat, Gmail OAuth, pemeriksaan dokumen dan jejak asal.</p>
            <span class="control-data-label">{{ $statementPage['label'] }} <span>· {{ $statementPage['note'] }}</span></span>
        </x-ui.workspace-heading-info>
    </div>
    <button type="button" class="v3-refresh" data-refresh-preview aria-label="Muat ulang data operasional"><x-ui.icon name="sync" :size="18"/></button>
</section>
@include('workspace.pages.statement-tabs')
@unless(($tab === 'Review & Approval' && $selectedImport) || ($selectedImport && request()->boolean('document_detail')))
    @include('workspace.operations.statement-feedback')
@endunless

@if($tab==='Upload Manual')
@include('workspace.pages.statement-upload-form')
@elseif($tab==='Email Inbox')
@include('workspace.pages.statement-inbox')
@if($operational)
<x-ui.statement-inbox-dialog id="inbox-gmail" title="Email Gmail" :auto-open="request()->anyFilled(['gmail_page', 'gmail_settings'])" data-inbox-clear="gmail_page gmail_settings">
@include('workspace.pages.gmail-inbox-messages')
@include('workspace.pages.gmail-connections')
@if($inboxCards) @include('workspace.pages.credit-card-document-mailboxes', $inboxCards) @endif
@if($fetchRuns->isNotEmpty())<x-ui.card title="Riwayat Pengambilan Gmail" icon="clock"><div class="control-scroll"><table><thead><tr><th>Run</th><th>Periode</th><th>Hasil</th><th>Dokumen Baru</th></tr></thead><tbody>@foreach($fetchRuns as $run)<tr @if(in_array($run->status,['queued','running'])) data-ops-job="{{ route('gmail.status',$run->id) }}" @endif><td>{{ substr($run->id,0,8) }}</td><td>{{ $run->period_start }} — {{ $run->period_end }}</td><td><span data-ops-status>{{ \App\Support\OperationMessage::status($run->status) }}</span><small data-ops-progress>{{ $run->processed_count }} pesan diperiksa</small><small data-ops-error data-error-code="{{ $run->error_code }}">{{ \App\Support\OperationMessage::forCode($run->error_code) }}</small></td><td>{{ $run->imported_count }}</td></tr>@endforeach</tbody></table></div></x-ui.card>@endif
</x-ui.statement-inbox-dialog>
@endif
@elseif($tab === 'Review & Approval')
@include('workspace.pages.statement-review-sources')
@elseif(in_array($tab,['PDF OCR Review','Spreadsheet Mapping'],true))
@include('workspace.operations.statement-review')
@else
@include('workspace.operations.import-scan-history')
@include('workspace.pages.statement-history-dialog')
@endif
<p role="status" data-ops-poll-state class="control-caption"></p>
</div>
@endsection
