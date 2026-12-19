@extends('layouts.dashboard-v3')
@section('title', 'Aturan Smart Matching')
@section('content')
@php
    $groupLabels = config('bank_matching.group_strategies');
    $weightLabels = [
        'amount' => 'Nominal', 'reference' => 'Referensi', 'relationship' => 'Relasi dokumen',
        'date' => 'Tanggal', 'business_partner' => 'Identitas pihak',
    ];
    $canDraft = app(\App\Services\AccessControl::class)->allows(auth()->user(), 'admin.roles');
    $canPublish = app(\App\Services\AccessControl::class)->allows(auth()->user(), 'bank.match.approve', $source->company_id);
@endphp
<div data-v2-reconciliation data-bank-rules class="v2-reconciliation">
    <section class="v3-page-header">
        <div class="v3-heading-copy">
            <h1>Aturan Smart Matching</h1>
            <p>SAP {{ $source->company_db }} · {{ $source->environment }} · {{ $published ? 'Versi '.$published->version.' aktif' : 'Aturan global aktif' }}</p>
        </div>
    </section>
    @if(session('status'))<p class="control-feedback" role="status">{{ session('status') }}</p>@endif
    @if(session('control_error'))<p class="control-feedback error" role="alert">{{ session('control_error') }}</p>@endif
    @if($errors->any())<p class="control-feedback error" role="alert">{{ $errors->first() }}</p>@endif

    <x-ui.card title="Aturan Aktif" icon="shield">
        <dl class="ops-source-facts">
            <dt>Rentang tanggal</dt><dd>±{{ $settings['date_tolerance_days'] }} hari</dd>
            <dt>Bobot</dt>
            <dd>{{ collect($weightLabels)->map(fn ($label, $key) => $label.' '.$settings['weights'][$key])->implode(' · ') }}</dd>
            <dt>Pencocokan grup</dt>
            <dd>{{ collect($groupLabels)->only(array_keys(array_filter($settings['group_policy']['strategies'])))->implode(' · ') ?: 'Nonaktif' }}</dd>
        </dl>
        <p class="control-caption">Pencocokan memakai rekening, referensi, mata uang, dan identitas pihak dari bukti sumber. Cadangan dan approval tetap mengikuti pemeriksaan kapasitas dan kewenangan.</p>
        @if($canDraft)
            <details class="ops-details" @if($errors->any()) open @endif>
                <summary>Buat draft aturan</summary>
                <form method="post" action="{{ route('bank.rules.draft', $source->id) }}" class="control-form" data-pending-form data-bank-rule-form>
                    @include('workspace.pages.v2.source-fields')
                    <label>Rentang tanggal pencarian (hari)
                        <input type="number" name="date_tolerance_days" value="{{ old('date_tolerance_days', $settings['date_tolerance_days']) }}" min="0" max="{{ config('bank_matching.max_date_tolerance_days') }}" required>
                    </label>
                    <fieldset class="bank-rule-options ops-wide">
                        <legend>Bobot kandidat · total 100</legend>
                        <div class="v2-filter-grid">
                            @foreach($weightLabels as $key => $label)
                                <label>{{ $label }}<input type="number" name="weights[{{ $key }}]" value="{{ old('weights.'.$key, $settings['weights'][$key]) }}" min="{{ in_array($key, ['amount','reference','relationship'], true) ? 1 : 0 }}" max="100" required></label>
                            @endforeach
                        </div>
                    </fieldset>
                    <fieldset class="bank-rule-options bank-rule-strategies ops-wide">
                        <legend>Strategi pencocokan grup</legend>
                        @foreach($groupLabels as $key => $label)
                            <input type="hidden" name="group_strategies[{{ $key }}]" value="0">
                            <label>
                                <input type="checkbox" name="group_strategies[{{ $key }}]" value="1" @checked((bool) old('group_strategies.'.$key, $settings['group_policy']['strategies'][$key]))>
                                {{ $label }}
                            </label>
                        @endforeach
                    </fieldset>
                    <button type="submit" class="control-button control-primary" data-pending-label="Menyimpan…">Simpan Draft</button>
                </form>
            </details>
        @endif
    </x-ui.card>
    <x-ui.card title="Versi Aturan" icon="clock">
        @forelse($rules as $rule)
            @php
                $versionGroups = $rule->definition['group_strategies'] ?? config('bank_matching.group_defaults');
                $enabled = collect($groupLabels)->only(array_keys(array_filter($versionGroups)))->implode(' · ');
            @endphp
            <article class="v2-candidate">
                <strong>Versi {{ $rule->version }} · {{ $rule->status === 'published' ? 'Dipublikasikan' : 'Draf' }}</strong>
                <p>±{{ $rule->definition['date_tolerance_days'] }} hari · Grup {{ $enabled ?: 'nonaktif' }}</p>
                <p>{{ collect($weightLabels)->map(fn ($label, $key) => $label.' '.$rule->definition['weights'][$key])->implode(' · ') }}</p>
                <small>Pembuat #{{ $rule->creator_id }} · Penerbit {{ $rule->publisher_id ? '#'.$rule->publisher_id : 'Belum ada' }}</small>
                @if($rule->status === 'draft' && auth()->id() !== $rule->creator_id && $canPublish)
                    <form method="post" action="{{ route('bank.rules.publish', $rule->id) }}" data-pending-form>
                        @include('workspace.pages.v2.source-fields')
                        <button type="submit" class="control-button" data-pending-label="Memeriksa…">Publikasikan Versi Ini</button>
                    </form>
                @endif
            </article>
        @empty
            <p class="ops-empty">Sumber ini memakai aturan global.</p>
        @endforelse
        {{ $rules->links() }}
    </x-ui.card>
    <a class="control-button" data-premium-nav href="{{ route('workspace.show',['module'=>'bank','mode'=>'operational','tab'=>'Matching']) }}">Kembali ke Matching</a>
</div>
@endsection
