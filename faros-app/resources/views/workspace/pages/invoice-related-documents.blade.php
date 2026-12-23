@php
    $relationLabels = [
        'IncomingPayments' => 'IP', 'VendorPayments' => 'OP',
        'DownPayments' => 'AR DP', 'PurchaseDownPayments' => 'AP DP',
        'CreditNotes' => 'AR CM', 'PurchaseCreditNotes' => 'AP CM',
        'JournalEntries' => 'JE', 'InternalReconciliations' => 'IR',
        'Invoices' => 'AR', 'PurchaseInvoices' => 'AP',
    ];
    $relatedGroups = [];
    $addRelated = function ($family, $key, $number = null, $missing = false) use (&$relatedGroups, $relationLabels) {
        if ($key === null && $number === null) return;
        $label = $relationLabels[$family] ?? 'Dokumen SAP';
        $reference = $number ? '#'.$number : '· DocNum belum tersedia';
        if (in_array($family, ['JournalEntries', 'InternalReconciliations'], true)) $reference = '#'.($number ?? $key);
        $relatedGroups[$family]['label'] = $label;
        $relatedGroups[$family]['documents'][(string) ($key ?? $number)] = $label.' '.$reference.($missing ? ' (detail belum tersedia)' : '');
    };
    foreach ($p['source_links'] ?? [] as $relation) {
        $addRelated($relation['family'], $relation['source_key'] ?? null, $relation['doc_num'] ?? null, ($relation['target_available'] ?? true) === false);
    }
    foreach ($p['applications'] ?? [] as $application) {
        if (in_array($p['family'], ['IncomingPayments', 'VendorPayments'], true)) {
            $family = $module === 'ar' ? 'Invoices' : 'PurchaseInvoices';
            $key = $application['invoice_key'] ?? null;
        } else {
            $family = match ($application['kind']) {
                'payment' => $module === 'ar' ? 'IncomingPayments' : 'VendorPayments',
                'credit' => $module === 'ar' ? 'CreditNotes' : 'PurchaseCreditNotes',
                'down_payment' => $module === 'ar' ? 'DownPayments' : 'PurchaseDownPayments',
                'journal' => 'JournalEntries', 'reconciliation' => 'InternalReconciliations',
                default => null,
            };
            $key = $application['source_key'] ?? null;
        }
        if ($family && $key !== null && !isset($relatedGroups[$family]['documents'][(string) $key])) $addRelated($family, $key);
    }
@endphp
@if($relatedGroups)
    <span class="invoice-related-documents">
        @foreach($relatedGroups as $family => $group)
            <a data-invoice-open="{{ $row->id }}" data-related-family="{{ $family }}"
               href="{{ $link(['selected' => $row->id]) }}"
               title="{{ implode('; ', $group['documents']) }}"
               aria-label="{{ implode('; ', $group['documents']) }}. Buka detail dokumen.">{{ $group['label'] }} ({{ count($group['documents']) }})</a>
        @endforeach
    </span>
@else
    <span aria-label="Belum ada relasi pada snapshot SAP">—</span>
@endif
