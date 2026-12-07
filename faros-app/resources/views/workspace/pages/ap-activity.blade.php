@extends('layouts.dashboard-v3')
@section('title','Aktivitas AP')
@section('content')
<section class="v3-page-header ops-heading"><button type="button" class="v3-page-symbol" data-v3-sidebar-toggle aria-controls="v3-primary-nav" aria-expanded="true" aria-label="Ciutkan navigasi"><x-ui.icon name="clock" :size="28"/></button><h1>Aktivitas Rekonsiliasi AP</h1></section>
<section class="control-card"><h1>Aktivitas Rekonsiliasi AP</h1><dl class="ops-source-facts"><dt>Event</dt><dd>{{ $event->id }}</dd><dt>Aktivitas</dt><dd>{{ $event->action }}</dd><dt>Waktu UTC</dt><dd>{{ $event->occurred_at }}</dd><dt>Entitas</dt><dd>{{ $event->entity_type }} · {{ $event->entity_id }}</dd><dt>Integritas</dt><dd>Signature event terverifikasi</dd><dt>Status / Versi</dt><dd>{{ $event->after_data['status']??'—' }} / {{ $event->after_data['version']??'—' }}</dd></dl><a class="control-button" href="{{ route('workspace.show',['module'=>'ap','mode'=>'operational']) }}">Kembali ke Rekonsiliasi AP</a></section>
@endsection
