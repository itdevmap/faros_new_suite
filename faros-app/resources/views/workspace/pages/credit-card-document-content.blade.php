@php
    $revision = request()->attributes->get('faros.context')['revision'] ?? '';
    $states = \App\Http\Controllers\CreditCardDocumentController::STATUSES;
    $messages = \App\Http\Controllers\CreditCardDocumentController::ISSUES;
@endphp

@unless($embedCards)
    <x-ui.card title="Tagihan Kartu Kredit" icon="statement">
        <x-slot:action>
            @if($uploadCards->isNotEmpty())
                <a class="control-button control-primary" data-premium-nav href="{{ route('workspace.show', ['module' => 'statements', 'tab' => 'Upload Manual', 'mode' => 'operational', 'document_type' => 'credit_card_statement']) }}">Upload Dokumen</a>
            @endif
        </x-slot:action>
        @include('workspace.pages.credit-card-document-list')
    </x-ui.card>
@endunless

@if($selected)
    @if($embedCards)
        <x-ui.statement-inbox-dialog id="card-detail" title="Detail Kartu Kredit" :auto-open="true"
            data-inbox-clear="card_filters[document] card_rows_page">
            @include('workspace.pages.credit-card-document-detail')
        </x-ui.statement-inbox-dialog>
    @else
        <section id="card-detail">
            @include('workspace.pages.credit-card-document-detail')
        </section>
    @endif
@endif

    @if(!$embedCards && $fetchRuns->isNotEmpty())
        <x-ui.card title="Riwayat Gmail Kartu Kredit" icon="clock">
            <p role="status" data-ops-poll-state class="control-caption"></p>
            <div class="control-scroll"><table><thead><tr><th>Periode</th><th>Status</th><th>Dokumen Masuk</th><th>Lampiran Dilewati</th></tr></thead><tbody>
                @foreach($fetchRuns as $run)
                    <tr @if(in_array($run->status,['queued','running'],true)) data-ops-job="{{ route('gmail.status',$run->id) }}" @endif>
                        <td>{{ $run->period_start }} – {{ $run->period_end }}</td>
                        <td><span data-ops-status>{{ \App\Support\OperationMessage::status($run->status) }}</span><small data-ops-progress>{{ $run->processed_count }} pesan diperiksa</small><small data-ops-error>{{ $run->error_code ? \App\Support\OperationMessage::forCode($run->error_code) : '' }}</small></td>
                        <td>{{ $run->imported_count }}</td><td>{{ $run->skipped_count }} @if($run->skipped_count)<small>Periksa lampiran di Gmail dan pilih kartu secara manual bila identitasnya ambigu.</small>@endif</td>
                    </tr>
                @endforeach
            </tbody></table></div>
        </x-ui.card>
    @endif
@unless($embedCards)
    @include('workspace.pages.credit-card-document-mailboxes')
@endunless
