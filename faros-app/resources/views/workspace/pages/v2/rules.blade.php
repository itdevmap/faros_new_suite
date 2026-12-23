@extends('layouts.dashboard-v3')
@section('title', 'Aturan Smart Matching')
@section('content')
@php
    $general = $settings['group_policy']['general'] ?? null;
    $evidenceLabels = config('bank_matching.general_group_evidence_labels');
    $groupLabels = config($general ? 'bank_matching.general_group_labels' : 'bank_matching.group_strategies');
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
            <dd>{{ collect($groupLabels)->only(array_keys(array_filter($general ?? $settings['group_policy']['strategies'])))->implode(' · ') ?: 'Nonaktif' }}</dd>
            @if($general)
                <dt>Bukti auto-match grup</dt><dd>{{ $evidenceLabels[$general['auto_match_evidence']] ?? $general['auto_match_evidence'] }}</dd>
                <dt>Batas anggota per sisi</dt><dd>{{ $general['max_components'] }}</dd>
                <dt>Rentang tanggal grup</dt><dd>±{{ $general['date_tolerance_days'] }} hari</dd>
            @endif
        </dl>
        <p class="control-caption">Aturan berlaku untuk seluruh bank dan jenis dokumen pada sumber yang dipilih. Sumber tanpa profil khusus mengikuti profil global. Mode grup unik langsung mencocokkan dan mengalokasikan total seimbang setelah pencarian lengkap serta pemeriksaan konflik, scope, dan kapasitas. Approval akhir mengikuti kewenangan existing.</p>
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
                    @if($general)
                    <fieldset class="bank-rule-options bank-rule-strategies ops-wide">
                        <legend>Bentuk grouping</legend>
                        @foreach($groupLabels as $key => $label)
                            <input type="hidden" name="grouping[{{ $key }}]" value="0">
                            <label><input type="checkbox" name="grouping[{{ $key }}]" value="1" @checked((bool) old('grouping.'.$key, $general[$key]))>{{ $label }}</label>
                        @endforeach
                    </fieldset>
                    <label>Bukti auto-match grup
                        <select name="grouping[auto_match_evidence]">
                            @foreach($evidenceLabels as $value => $label)
                                <option value="{{ $value }}" @selected(old('grouping.auto_match_evidence', $general['auto_match_evidence']) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Maksimum anggota per sisi
                        <input type="number" name="grouping[max_components]" min="2" max="{{ config('bank_matching.max_group_components') }}" value="{{ old('grouping.max_components', $general['max_components']) }}" required>
                    </label>
                    <label>Rentang tanggal anggota grup (hari)
                        <input type="number" name="grouping[date_tolerance_days]" min="0" max="{{ config('bank_matching.max_date_tolerance_days') }}" value="{{ old('grouping.date_tolerance_days', $general['date_tolerance_days']) }}" required>
                    </label>
                    <label>Minimum panjang referensi bersama
                        <input type="number" name="grouping[min_reference_length]" min="3" max="64" value="{{ old('grouping.min_reference_length', $general['min_reference_length']) }}" required>
                    </label>
                    @else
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
                    @endif
                    <button type="submit" class="control-button control-primary" data-pending-label="Menyimpan…">Simpan Draft</button>
                </form>
            </details>
        @endif
    </x-ui.card>
    <x-ui.card title="Versi Aturan" icon="clock">
        @forelse($rules as $rule)
            @php
                $versionGroups = $rule->definition['grouping'] ?? $rule->definition['group_strategies'] ?? [];
                $versionLabels = config(isset($rule->definition['grouping']) ? 'bank_matching.general_group_labels' : 'bank_matching.group_strategies');
                $enabled = collect($versionLabels)->only(array_keys(array_filter($versionGroups)))->implode(' · ');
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
