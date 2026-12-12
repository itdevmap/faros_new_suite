@extends('layouts.dashboard-v3')
@section('title','Monitoring Perlu Diperiksa')
@section('content')
<section class="v3-page-header"><div class="v3-heading-copy"><h1>Monitoring Perlu Diperiksa</h1><x-ui.workspace-heading-info><p>Hasil belum dapat ditampilkan dengan bukti dan batas pemrosesan yang tersedia.</p></x-ui.workspace-heading-info></div></section>
<x-ui.card title="Pemeriksaan Sumber / Periode" icon="shield"><p class="control-feedback error" role="alert">{{ $error }}</p><form method="get" class="control-actions"><input type="hidden" name="mode" value="operational"><input type="hidden" name="tab" value="Command Center"><label>Dari<input type="date" name="period_start" required></label><label>Sampai<input type="date" name="period_end" max="{{ now()->toDateString() }}" required></label><button class="control-button control-primary">Periksa Periode Baru</button></form><a class="control-link" data-premium-nav href="{{ route('context.index') }}">Periksa Sumber Global</a></x-ui.card>
@endsection
