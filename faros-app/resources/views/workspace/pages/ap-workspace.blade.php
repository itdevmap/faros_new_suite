@extends('layouts.dashboard-v3')
@section('title','Rekonsiliasi AP')
@section('content')
@php
$money=fn($v)=>$v===null?'Belum tersedia':app(\App\Support\OperationalDashboard::class)->money((string)$v,$currency);
$displayOpen=fn($p)=>$currentBasis&&$p['family']==='PurchaseInvoices'?($p['portfolio']['open']??null):$p['open_amount'];
$displayDue=fn($p)=>$currentBasis&&$p['family']==='PurchaseInvoices'?($p['portfolio']['due_date']??null):$p['due_date'];
$displayTotal=fn($p)=>\App\Services\Reconciliation\InvoiceDisplayAmount::forDocument($p,$currentBasis);
$labels=['MATCHED'=>'Matched','PARTIAL_MATCH'=>'Partial Match','NEEDS_REVIEW'=>'Perlu Review','UNMATCHED'=>'Unmatched','DISCREPANCY'=>'Selisih','WAITING_SOURCE'=>'Menunggu Data SAP','EXCLUDED'=>'Cancelled'];
$closedStatus = \App\Services\Reconciliation\ClosedInvoiceStatus::KEY;
$closedLabel = \App\Services\Reconciliation\ClosedInvoiceStatus::LABEL;
$isClosedUnmatched = fn ($document) => \App\Services\Reconciliation\ApExceptions::isClosedUnmatched($document['family'], $document['sap_status'], $document['matching_status']);
$invoiceLabels = array_replace($labels, ['WAITING_SOURCE' => 'Bukti SAP belum lengkap'], \App\Services\Reconciliation\InvoiceMatchingStatus::LABELS);
$invoiceStatusCode = fn ($document) => $document['family'] === 'PurchaseInvoices'
    ? \App\Services\Reconciliation\InvoiceMatchingStatus::forInvoice($document['sap_status'], $document['matching_status'])
    : $document['matching_status'];
$filterLabels = $tab === 'Outgoing Payments' ? $labels : $invoiceLabels;
$statusFilterCounts = $tab === 'Outgoing Payments' ? $summary['payment_counts'] : $summary['invoice_status_counts'];
$bucketLabels=['not_due'=>'Belum jatuh tempo','0_30'=>'0–30 hari','31_60'=>'31–60 hari','61_90'=>'61–90 hari','90_plus'=>'>90 hari','unknown'=>'Tanggal belum terbukti'];
$link = function (array $extra) use ($tab) {
    $page = isset($extra['selected']) && ($extra['tab'] ?? $tab) === $tab ? request()->query('page') : null;
    $balanceFinding = ($extra['tab'] ?? $tab) === $tab ? request()->query('balance_finding') : null;
    return request()->fullUrlWithQuery(array_replace(['page'=>$page,'selected'=>null,'task_id'=>null,'case_id'=>null,'balance_finding'=>$balanceFinding], $extra));
};
$sapInvoiceCount = fn ($status) => $runs ? $summary['sap_status_counts'][$status].' invoice' : 'Belum tersedia';
$caseStatus=['draft'=>'DRAFT','submitted'=>'IN REVIEW','reviewed'=>'PENDING APPROVAL','approved'=>'FINALIZED','changes_requested'=>'RETURNED','rejected'=>'REJECTED'];
$canShowSubtotal=$summary['coverage_complete']&&($summary['active_documents']??$summary['documents'])>$summary['unknown_open']&&(!$currentBasis||count($portfolioStats['as_of'])===1);
$openPartial=$summary['open']===null&&$canShowSubtotal;
$overduePartial=$summary['overdue']===null&&$canShowSubtotal;
$kpiOpen=$summary['open']??($openPartial?$summary['known_open']:null);
$kpiOverdue=$summary['overdue']??($overduePartial?$summary['known_overdue']:null);
$kpiUnapplied = $summary['unapplied'] ?? (\App\Support\Decimal::cmp($summary['known_unapplied'], '0') > 0 ? $summary['known_unapplied'] : null);
$pendingPayments = $summary['unknown_payments'];
$pendingDocumentCount = $summary['pending_payment_document_count'] ?? 0;
$pendingDocumentTotal = $summary['pending_payment_document_total'] ?? null;
$showPendingValue = $kpiUnapplied === null && $pendingPayments > 0;
$paymentTitle = $showPendingValue ? 'Pembayaran menunggu verifikasi' : 'Pembayaran belum dialokasikan';
$paymentValue = $showPendingValue && $pendingDocumentTotal !== null ? $money($pendingDocumentTotal) : $money($kpiUnapplied);
$paymentNote = match (true) {
    $showPendingValue && $pendingDocumentCount === $pendingPayments => 'Nilai dokumen · sisa belum terverifikasi',
    $showPendingValue && $pendingDocumentCount > 0 => 'Nilai '.$pendingDocumentCount.' dari '.$pendingPayments.' dokumen · sisa belum terverifikasi',
    $showPendingValue => 'Nilai dokumen dan sisa belum terverifikasi',
    $summary['unapplied'] === null && $kpiUnapplied !== null => 'Subtotal sisa terverifikasi',
    default => null,
};
$pendingPaymentLink = $pendingPayments > 0 ? $link([
    'tab' => 'Outgoing Payments', 'payment_state' => 'PENDING_VERIFICATION',
    'matching_status' => null, 'document_key' => null,
]) : null;
$overdueNote = trim(($overduePartial ? 'Subtotal diketahui. ' : '')
    .implode(' · ', array_filter([
        $summary['overdue_count'] ? $summary['overdue_count'].' lewat tempo' : null,
        $summary['due_soon_count'] ? $summary['due_soon_count'].' jatuh tempo dalam 7 hari' : null,
    ])));
@endphp
<link rel="stylesheet" href="{{ asset('css/ar-workspace.css') }}?v={{ filemtime(public_path('css/ar-workspace.css')) }}">
<div class="ar-v2-workspace ar-panel-layout" data-ap-tab="{{ $tab }}" data-ap-workspace data-ar-tab="{{ $tab }}" data-ar-workspace data-canonical-page="ap" data-page-contract="faros.ap.v2">
<section class="v3-page-header ar-heading"><span class="v3-page-symbol" aria-hidden="true"><x-ui.icon name="users" :size="32"/></span><div class="v3-heading-copy"><h1>Rekonsiliasi AP</h1><x-ui.workspace-heading-info><small class="ar-heading-context">{{ $environment }} · {{ $verifiedSourceCount ?? count($runs) }}/{{ $sources->count() }} sumber dianalisis · Cut-off {{ $cutoff }} · {{ $currency }}</small></x-ui.workspace-heading-info></div><button type="button" class="v3-refresh" data-refresh-preview aria-label="Muat ulang AP"><x-ui.icon name="sync" :size="18"/></button></section>
@if(session('status'))<p class="control-feedback" role="status">{{ session('status') }}</p>@endif
@if(session('control_error'))<p class="control-feedback error" role="alert">{{ session('control_error') }}</p>@endif
@if($errors->any())<div class="control-feedback error" role="alert"><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
@if($processing)<p class="ar-automation-status" role="status" data-ar-analysis-pending="{{ implode(',',$processing) }}">Analisis dokumen SAP sedang berjalan.</p>@endif
@include('workspace.pages.bank-handoff-context')
<div class="ar-context-tools">
@include('workspace.pages.invoice-period-tools')
@include('workspace.pages.ap-portfolio-basis')
@if($pending || $issues || !$summary['coverage_complete'])<details class="ar-coverage" @if(!$runs) open @endif><summary>Cakupan analisis @if($summary['unknown_open']) · {{ $summary['unknown_open'] }} saldo belum terbukti @endif</summary>@if(!$summary['coverage_complete'])<p>{{ $runs ? 'Hasil mencakup sumber yang selesai dianalisis.' : 'Belum ada sumber yang selesai dianalisis.' }}</p>@endif @foreach($issues as $issue)<p>Sumber #{{ $issue['source_id'] }}: {{ $issue['reason'] }}</p>@endforeach</details>@endif
</div>
<section class="ar-overview" aria-label="Ringkasan AP dan aging">
<div class="ar-kpis" data-ar-kpis>
@foreach([
 [$currentBasis?'Utang Outstanding (SAP)':'Utang Terbukti (Cut-off)',$money($kpiOpen),'coins','amber',($openPartial?'Subtotal diketahui. ':'').($summary['unknown_open']?$summary['unknown_open'].' saldo belum terbukti':null)],
 [$paymentTitle,$paymentValue,'coins','green',$paymentNote,$pendingPaymentLink],
 ['Invoice Jatuh Tempo',$money($kpiOverdue),'clock','amber',$overdueNote],
 ['Auto Matched',$money($summary['automatic_amount']),'check','green',$summary['automatic_matches'].' invoice'],
 ['Invoice Open (SAP)', $sapInvoiceCount('OPEN'), 'statement', 'green', null],
 ['Invoice Closed (SAP)', $sapInvoiceCount('CLOSED'), 'check', 'green', null]
] as $card)
@php([$title, $value, $icon, $tone, $note, $href] = array_pad($card, 6, null))
<article class="ar-kpi ar-tone-{{ $tone }}"><span class="ar-icon"><x-ui.icon :name="$icon" :size="24"/></span><div>
    <h2>{{ $title }}</h2><strong>{{ $value }}</strong>
    @if($note !== null && $note !== '')<small>{{ $note }}</small>@endif
    @if($href)<small><a class="control-link" data-premium-nav href="{{ $href }}">Lihat {{ $pendingPayments }} pembayaran</a></small>@endif
</div></article>
@endforeach
</div>
<div class="ar-summary-row">
@include('workspace.pages.invoice-reconciliation-progress', ['moduleLabel' => 'AP', 'invoiceStatusCounts' => $summary['invoice_status_counts'], 'progressLabels' => $invoiceLabels])
<section class="ar-card"><div class="ar-card-title"><h2><x-ui.icon name="clock" :size="20"/>Rangkuman Aging Utang</h2><a data-premium-nav href="{{ $link(['tab'=>'AP Aging']) }}">Lihat Detail</a></div><div class="ar-aging-summary">@foreach(array_slice($bucketLabels,0,5,true) as $b=>$label)<a data-premium-nav href="{{ $link(['tab'=>'AP Aging','aging_bucket'=>$b]) }}"><strong>{{ $label }}</strong><span class="faros-amount">{{ $money($currentBasis&&count($portfolioStats['as_of'])>1?null:$summary['aging'][$b]) }}</span><small>{{ $summary['aging_counts'][$b] }} invoice</small></a>@endforeach</div>@if($currentBasis && count($portfolioStats['as_of']) > 1)
<small class="ar-muted ar-aging-warning">Pilih satu sumber untuk melihat nominal aging.</small>
@elseif(!$summary['coverage_complete'] || $summary['unknown_open'] || $summary['aging_counts']['unknown'])
<small class="ar-muted ar-aging-warning">Aging mencakup saldo dengan tanggal jatuh tempo yang terbukti.</small>
@endif</section></div>
</section>
<details class="ar-journeys"><summary aria-label="Navigasi halaman AP">{{ $tab }} <span aria-hidden="true">⌄</span></summary><nav class="control-tabs ar-tabs" aria-label="Rekonsiliasi AP">@foreach($definition['tabs'] as $name)<a data-premium-nav href="{{ $link(['tab'=>$name,'matching_status'=>null,'aging_bucket'=>null]) }}" @if($tab===$name) aria-current="page" @endif>{{ $name }}</a>@endforeach</nav></details>
@if($tab==='Pembayaran Holding')
<section class="ar-card"><h2>Pembayaran Holding</h2><p>Gunakan bukti AP yang sudah disetujui dan clearing independen. Dashboard memakai analisis tersimpan; tindakan keuangan tetap memeriksa sumber asli.</p>@include('workspace.operations.holding')</section>
@elseif($tab==='Approval')
<section class="ar-card"><h2>Approval &amp; Snapshot AP</h2><p>Review sumber dan proposal alokasi memakai kewenangan serta approval existing. Status SAP, matching dan workflow tetap terpisah.</p>@if($case)<h3>Kasus #{{ substr($case->id,0,8) }} · {{ $caseStatus[$case->status]??$case->status }} · v{{ $case->version }}</h3><p>{{ ($case->payload['kind']??'')==='ap_allocation'?'Proposal/atribusi FAROS — tidak mengurangi saldo SAP.':'Review bukti sumber SAP.' }}</p><div class="control-actions">@foreach(['submit'=>'Submit Review','review'=>'Review Bukti','return'=>'Kembalikan','reject'=>'Tolak','approve'=>'Approve FAROS'] as $action=>$label)@php($permission='ap.'.(in_array($action,['return','reject'],true)?'review':$action))<form method="post" action="{{ route('documents.transition',['module'=>'ap','case'=>$case->id,'action'=>$action]) }}" data-pending-form>@include('workspace.pages.v2.source-fields')<input type="hidden" name="version" value="{{ $case->version }}"><button type="submit" class="control-button" @disabled(!app(\App\Services\AccessControl::class)->allows(auth()->user(),$permission,$case->company_id)||in_array($case->status,['approved','rejected'])) data-pending-label="Memvalidasi…">{{ $label }}</button></form>@endforeach</div>@endif
<div class="ar-table-scroll"><table><thead><tr><th>Kasus</th><th>Cut-off</th><th>Workflow FAROS</th><th>Detail</th></tr></thead><tbody>@forelse($cases as $item)<tr><td>#{{ substr($item->id,0,8) }}</td><td>{{ $item->cutoff }}</td><td>{{ $caseStatus[$item->status]??$item->status }}</td><td><a data-premium-nav href="{{ $link(['tab'=>'Approval','case_id'=>$item->id]) }}">Buka Bukti</a></td></tr>@empty<tr><td colspan="4">Belum ada review dalam scope.</td></tr>@endforelse</tbody></table></div>{{ $cases->links() }}</section>
@elseif($tab==='Exception & Review')
@include('workspace.pages.ap-exceptions')
@elseif($tab==='Laporan AP')
<section class="ar-card"><h2>Laporan AP</h2><p>Outstanding, aging, sumber bukti dan review disajikan melalui Laporan existing. Capture dan ekspor mengikuti hak akses laporan.</p>@if(app(\App\Services\Reporting\ReportRegistry::class)->companyIds(auth()->user(),'ap'))<a class="control-button control-primary" href="{{ route('reports.index',['kind'=>'ap']) }}">Buka Laporan AP</a>@else<p>Hak akses Laporan AP belum tersedia pada akun ini.</p>@endif</section>
@else
@if($tab==='AP Aging')<details class="ar-card ar-historical-gl"><summary>AR-to-GL &amp; Bukti Saldo Historis</summary><div class="ar-table-scroll"><table><thead><tr><th>Sumber / Akun Kontrol</th><th>Saldo GL Historis</th><th>Subledger Open</th><th>Selisih</th><th>Kelengkapan</th></tr></thead><tbody>@foreach(collect($runs)->unique('sap_data_source_id') as $run)@foreach($run->payload['coverage']['gl']??[] as $controlCode=>$gl)<tr><td>{{ $run->company_db }}<small>{{ $controlCode }}</small></td><td><span class="faros-amount">{{ $money($gl['gl_balance']) }}</span></td><td><span class="faros-amount">{{ $money($gl['subledger_open']) }}</span></td><td><span class="faros-amount">{{ $money($gl['difference']) }}</span></td><td>{{ $gl['status']==='balanced'?'Seimbang dalam scope':'Perlu bukti / pemeriksaan' }}</td></tr>@endforeach @endforeach</tbody></table></div><p class="ar-muted">Saldo historis memerlukan baseline dan cakupan subledger lengkap. Nilai current SAP atau kesamaan nominal tidak melengkapi bukti historis.</p></details>@endif
<div class="ar-work-grid">
@include('workspace.pages.invoice-workspace-filters', [
    'moduleLabel' => 'AP', 'paymentTab' => 'Outgoing Payments',
    'partnerLabel' => 'Supplier', 'partnerOptions' => $supplierOptions,
])
<section class="ar-card ar-invoice-list"><div class="ar-card-title"><h2><x-ui.icon name="statement" :size="20"/>{{ $tab==='Outgoing Payments'?'Outgoing Payments':'Daftar Invoice AP' }} <small>({{ $rows->total() }})</small></h2></div>
@include('workspace.pages.invoice-workspace-status', ['documentCount' => $tab === 'Outgoing Payments' ? $summary['payments'] : $summary['documents']])
@include('workspace.pages.ap-invoice-table')<div class="ar-pagination"><small>{{ $rows->firstItem()??0 }}–{{ $rows->lastItem()??0 }} dari {{ $rows->total() }}</small><label class="ar-pagesize">Baris per halaman<select name="per_page" form="ar-list-filters" aria-label="Baris per halaman">@foreach([8,10,15,25,50] as $size)<option value="{{ $size }}" @selected((int)request('per_page',$tab==='Dashboard AP'?8:15)===$size)>{{ $size }}</option>@endforeach</select></label><button class="ar-pagesize-apply" type="submit" form="ar-list-filters" aria-label="Terapkan jumlah baris">↵</button>@include('workspace.pages.ap-pagination')</div></section>
@include('workspace.pages.ap-detail')
</div>
@endif
@if(in_array($tab, ['AP Aging', 'Outstanding AP'], true))
@include('workspace.pages.ap-portfolio-summary')
@endif
<details class="ar-followups ar-disclosure">
<summary>Tindak lanjut, aktivitas &amp; utang terbesar</summary>
<div class="ar-bottom-grid">
<section class="ar-card"><div class="ar-card-title"><h2><x-ui.icon name="shield" :size="20"/>Tindak Lanjut</h2><a data-premium-nav href="{{ $link(['tab'=>'Exception & Review']) }}">Lihat Semua</a></div><a class="ar-followup" data-premium-nav href="{{ $link(['tab'=>'Outgoing Payments','payment_state'=>'UNAPPLIED']) }}">Lihat pembayaran belum dialokasikan</a>@foreach($tasks->take(2) as $item)<a class="ar-followup" data-premium-nav href="{{ $link(['tab'=>'Exception & Review','task_id'=>$item->id]) }}">{{ $item->category === $closedStatus ? $closedLabel : str_replace('_',' ',$item->category) }}<small>{{ $item->state }} · {{ $item->priority }}</small></a>@endforeach</section>
<section class="ar-card"><h2><x-ui.icon name="clock" :size="20"/>Aktivitas Terbaru</h2>@forelse($activities as $event)<a class="ar-activity" data-premium-nav href="{{ route('ap.activity',$event->id) }}"><span class="ar-activity-dot"></span><span><strong>{{ str_replace(['ap.','_'],['',' '],$event->action) }}</strong><small>{{ $event->occurred_at }} UTC</small></span></a>@empty<p class="ar-empty">Belum ada aktivitas AP pada scope ini.</p>@endforelse</section>
<section class="ar-card"><div class="ar-card-title"><h2><x-ui.icon name="users" :size="20"/>Top Suppliers Outstanding</h2><a data-premium-nav href="{{ $link(['tab'=>'Outstanding AP']) }}">Lihat Detail</a></div>@forelse($topSuppliers as $supplier)<a class="ar-top-customer" data-premium-nav href="{{ $link(['tab'=>'Outstanding AP','card_hash'=>$supplier['card_hash']]) }}"><span class="ar-rank">{{ $loop->iteration }}</span><span data-ar-private>{{ $supplier['name'] }}</span><strong><span class="faros-amount">{{ $money($supplier['amount']) }}</span></strong></a>@empty<p class="ar-empty">Belum ada saldo positif yang dapat dibuktikan.</p>@endforelse<small class="ar-muted">Peringkat berdasarkan saldo diketahui pada mata uang terpilih.</small></section></div>
</details>
</div>
@endsection
