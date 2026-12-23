    @if($wbCanAccept || $wbCanOpenReview || ($wbBatchCase && $wbReviewAvailable) || $workbench['dismissAllowed'])
        <div class="wb-decision-actions" @if($wbReviewAvailable) data-bank-approval-handoff @endif>
            @if($wbBatchCase && $wbReviewAvailable)
                <a class="control-button" href="#bank-batch-approval">Review alokasi manual</a>
            @elseif($wbCanOpenReview)
                <a class="control-button control-primary" href="{{ request()->fullUrlWithQuery(['case_id'=>$wbState->reconciliation_case_id]) }}#bank-review-approval">Review alokasi manual</a>
            @elseif($wbCanAccept)
                <form method="post" action="{{ route('bank.matching.accept') }}" data-pending-form>
                    @include('workspace.pages.v2.source-fields')
                    <input type="hidden" name="result_ids[]" value="{{ $workbench['result']->id }}">
                    <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <button class="control-button control-primary" type="submit" data-bank-allocation-review data-pending-label="Memeriksa bukti…">Ajukan review alokasi</button>
                </form>
            @endif
            @if($workbench['dismissAllowed'])
                <form method="post" action="{{ route('bank.matching.dismiss', $workbench['result']->id) }}" data-pending-form>
                    @include('workspace.pages.v2.source-fields')
                    <input type="hidden" name="version" value="{{ $wbState->version }}">
                    <button class="control-button wb-release-button" type="submit" data-pending-label="Memeriksa bukti…">{{ isset($workbench['resultPayload']['group']) ? 'Batalkan pencocokan grup' : ($wbState->matching_status === 'MATCHED' ? 'Batalkan pencocokan' : 'Tolak saran') }}</button>
                </form>
            @endif
        </div>
    @endif
