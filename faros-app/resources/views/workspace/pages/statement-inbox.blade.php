@php
    $allowUpload = $operational && in_array('Upload Manual', $definition['inbox_tools'], true)
        && ($uploadAccounts->isNotEmpty() || $uploadCards->isNotEmpty());
    $allowCards = $operational && in_array($definition['credit_card_tab'], $definition['inbox_tools'], true);
@endphp

<div id="inbox-documents" class="canonical-inbox-grid" data-canonical-workspace="statement-inbox">
    <x-ui.card :title="$inboxCards ? 'Dokumen Kartu Kredit' : 'Dokumen Perlu Ditangani'" icon="statement">
        @if($allowUpload || $allowCards || $operational)
            <div class="statement-inbox-actions" data-inbox-actions>
                @if($allowUpload)
                    <button type="button" class="control-button control-primary" data-control-dialog="inbox-upload" aria-haspopup="dialog">
                        <x-ui.icon name="upload" :size="18"/> Upload Dokumen
                    </button>
                    <noscript><a class="control-link" href="{{ route('workspace.show', ['module'=>'statements','tab'=>'Upload Manual','document_type'=>$uploadType]) }}">Upload Dokumen</a></noscript>
                @endif
                @if($operational)
                    <button type="button" class="control-button" data-control-dialog="inbox-gmail" aria-haspopup="dialog">
                        <x-ui.icon name="mail" :size="18"/> Email Gmail
                    </button>
                @endif
                @if($allowCards)
                    <form method="get" action="{{ route('workspace.show', ['module'=>'statements']) }}" class="statement-inbox-kind">
                        <input type="hidden" name="tab" value="Email Inbox">
                        @if(request()->filled('company_id'))<input type="hidden" name="company_id" value="{{ request('company_id') }}">@endif
                        <label>Jenis dokumen
                            <select name="jenis_dokumen" data-inbox-kind>
                                @if(in_array('Review & Approval', $definition['tabs'], true))
                                    <option value="bank" @selected($inboxKind === 'bank')>Bank</option>
                                @endif
                                <option value="kartu-kredit" @selected($inboxKind === 'kartu-kredit')>Kartu Kredit</option>
                            </select>
                        </label>
                        <noscript><button type="submit" class="control-button">Terapkan</button></noscript>
                    </form>
                @endif
            </div>
        @endif

        @if($inboxCards)
            @include('workspace.pages.credit-card-document-list', $inboxCards)
        @else
        <form method="get" class="canonical-inbox-filter" aria-label="Filter dokumen inbox">
            <input type="hidden" name="tab" value="Email Inbox">
            <input type="hidden" name="jenis_dokumen" value="bank">
            <label class="statement-inbox-search">ID dokumen
                <input type="search" name="q" value="{{ request('q') }}" maxlength="36" placeholder="Cari awalan ID dokumen" pattern="[A-Za-z0-9-]*">
            </label>
            <label>Asal
                <select name="origin">
                    <option value="">Semua asal</option>
                    <option value="gmail" @selected(request('origin') === 'gmail')>Gmail</option>
                    <option value="manual" @selected(request('origin') === 'manual')>Upload manual</option>
                </select>
            </label>
            <label>Status
                <select name="status">
                    <option value="">Semua status</option>
                    @foreach(['quarantined'=>'Karantina', 'ready'=>'Siap diparsing', 'rejected'=>'Ditolak'] as $key => $label)
                        <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div class="statement-inbox-filter-actions">
                <button class="control-button" type="submit">Filter</button>
                @if(request()->anyFilled(['q', 'origin', 'status']))
                    <a class="control-link" data-premium-nav href="{{ route('workspace.show', ['module'=>'statements', 'tab'=>'Email Inbox']) }}">Reset</a>
                @endif
            </div>
        </form>

        <div class="control-scroll statement-inbox-list-scroll" role="region" aria-label="Daftar dokumen masuk" tabindex="0">
            <table class="statement-inbox-list">
                <thead><tr><th>Dokumen</th><th>Diterima / Asal</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse($statementPage['messages'] as $message)
                        @php($selected = $selectedImport?->id === $message['id'])
                        <tr @class(['canonical-selected-row' => $selected])>
                            <td>
                                <a class="control-link" href="{{ $message['url'] }}" aria-haspopup="dialog"
                                    @if($selected) aria-current="true" data-inbox-trigger="inbox-document-detail" @endif>{{ $message['subject'] }}</a>
                                <small>{{ $message['format'] }}</small>
                            </td>
                            <td>{{ $message['received'] }}<small>{{ $message['sender'] }}</small></td>
                            <td>{{ $message['status'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="ops-empty">Tidak ada dokumen yang perlu ditangani sesuai filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
            @include('workspace.pages.statement-inbox-pagination', ['pageItems' => $imports])
        @endif
    </x-ui.card>
</div>

@if($inboxKind === 'bank')
    @include('workspace.pages.statement-document-dialogs')
@endif
@if($allowUpload)
    <x-ui.statement-inbox-dialog id="inbox-upload" title="Upload Dokumen">
        @include('workspace.pages.statement-upload-form', ['returnToInbox' => true])
    </x-ui.statement-inbox-dialog>
@endif
@if($inboxCards)
    @include('workspace.pages.credit-card-document-content', $inboxCards)
@endif
