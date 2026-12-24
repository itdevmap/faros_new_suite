    @if($workbench['dismissAllowed'])
        <div class="wb-decision-actions">
            @if($workbench['dismissAllowed'])
                <form method="post" action="{{ route('bank.matching.dismiss', $workbench['result']->id) }}" data-pending-form>
                    @include('workspace.pages.v2.source-fields')
                    <input type="hidden" name="version" value="{{ $wbState->version }}">
                    <button class="control-button wb-release-button" type="submit" data-pending-label="Memeriksa bukti…">{{ isset($workbench['resultPayload']['group']) ? 'Batalkan pencocokan grup' : ($wbState->matching_status === 'MATCHED' ? 'Batalkan pencocokan' : 'Tolak saran') }}</button>
                </form>
            @endif
        </div>
    @endif
