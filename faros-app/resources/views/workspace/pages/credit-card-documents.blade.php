@extends('layouts.dashboard-v3')
@section('title', 'Dokumen Kartu Kredit')
@section('content')
<section class="v3-page-header ops-heading">
    <span class="v3-page-symbol" aria-hidden="true"><x-ui.icon name="credit-card" :size="34"/></span>
    <div class="v3-heading-copy"><h1>Dokumen Kartu Kredit</h1></div>
</section>
@include('workspace.pages.statement-tabs')
@include('workspace.pages.master-feedback')
@include('workspace.pages.credit-card-document-content')
@endsection
