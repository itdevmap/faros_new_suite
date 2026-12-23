<div class="bank-gl-controls">
    <details class="bank-gl-disclosure bank-gl-filters" @if($errors->hasAny(['account_id', 'snapshot_id', 'statement_snapshot_id'])) open @endif>
        <summary>
            <span>Rekening &amp; periode</span>
            @if($account)
                <small>{{ $account->bank_code }} · ••••{{ $account->last_six }} · {{ $account->currency_code }}</small>
            @endif
        </summary>
        <div class="bank-gl-filter-grid">
            <section>
                <h3>Sumber perbandingan</h3>
                @include('workspace.pages.bank-filters', ['embeddedBankGl' => true])
            </section>
            @if($account && $snapshot)
                <section>
                    <h3>Rekening koran</h3>
                    <form method="get" class="control-filter">
                        @foreach(['mode'=>'operational', 'tab'=>'Bank-to-GL', 'environment'=>$environment, 'account_id'=>$account->id, 'snapshot_id'=>$snapshot->id, 'cutoff'=>$cutoff] as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        @if($bankGlRange ?? null)
                            <input type="hidden" name="period_start" value="{{ $bankGlRange[0] }}">
                            <input type="hidden" name="period_end" value="{{ $bankGlRange[1] }}">
                        @endif
                        <label>Periode rekening koran
                            <select name="statement_snapshot_id">
                                <option value="">Otomatis · periode terbaru yang tercakup</option>
                                @foreach($statementSnapshots as $s)
                                    <option value="{{ $s->id }}" @selected(($bankGlAnalysis['statement_id'] ?? request('statement_snapshot_id')) === $s->id)>{{ $s->period_start }} — {{ $s->period_end }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="control-button">Terapkan</button>
                    </form>
                </section>
            @endif
        </div>
    </details>
    <button type="button" class="control-button bank-gl-transfer-link" data-control-dialog="bank-transfer" aria-haspopup="dialog" aria-controls="bank-transfer">
        <x-ui.icon name="sync" :size="16"/> Transfer
    </button>
</div>
