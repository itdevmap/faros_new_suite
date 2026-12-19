@if(! in_array($selectedStatement->status, ['approved', 'superseded'], true) && (! $compactApproval || in_array(true, $actionAbilities, true)))
    <div class="control-actions ops-approval-actions">
        @foreach(array_intersect_key(['submit' => 'Ajukan Review', 'review' => 'Review Bukti', 'return' => 'Kembalikan ke Maker', 'approve' => 'Approve for Reconciliation'], array_flip($workflowActions ?? ['submit', 'review', 'return', 'approve'])) as $action => $label)
            @php($allowed = $actionAbilities[$action] ?? false)
            @continue($compactApproval && ! $allowed)
            <form method="post" action="{{ route('statement.'.$action, ['statement' => $selectedStatement->id] + ($workflowReturn ?? [])) }}" data-pending-form>
                @include('workspace.pages.v2.source-fields')
                <input type="hidden" name="version" value="{{ $selectedStatement->version }}">
                @if($tab === 'Review & Approval')
                    @foreach(\Illuminate\Support\Arr::only($filters, ['workflow_stage', 'company_id', 'account_id']) as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                @endif
                <button type="submit" @class(['control-button', 'control-primary' => $allowed && $action !== 'return']) @disabled(! $allowed) data-pending-label="Memproses…">{{ $label }}</button>
            </form>
        @endforeach
    </div>
@endif
