@php($documentCompany = $companiesById->get($selectedRun?->company_id))
<dt>BU / Perusahaan</dt>
<dd class="ar-detail-company">
    {{ $documentCompany?->company_code ?? $selectedRun?->company_db ?? 'Belum tersedia' }}
    @if($documentCompany && $documentCompany->company_name !== $documentCompany->company_code)
        <small>{{ $documentCompany->company_name }}</small>
    @endif
</dd>
