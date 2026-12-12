@php($documentCompany = $companiesById->get($documentRun?->company_id))
<a data-premium-nav href="{{ $link(['selected' => $row->id]) }}">
    <strong>{{ $p['doc_num'] }}</strong>
    <small class="ar-document-company" @if($documentCompany) title="{{ $documentCompany->company_name }}" @endif>
        BU {{ $documentCompany?->company_code ?? $documentRun?->company_db ?? '—' }}
    </small>
</a>
