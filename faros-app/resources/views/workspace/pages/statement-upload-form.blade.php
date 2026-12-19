@php
    $bankAccounts = $uploadAccounts ?? collect();
    $cards = $uploadCards ?? collect();
    $canChooseCard = in_array($definition['credit_card_tab'], $definition['inbox_tools'], true);
    $types = ['bank_statement' => 'Rekening Koran'];
    if ($canChooseCard) {
        $types['credit_card_statement'] = 'Kartu Kredit';
    }
    $previousType = old('document_type', $uploadType ?? 'bank_statement');
    $type = is_string($previousType) && isset($types[$previousType]) ? $previousType : 'bank_statement';
    $selectingCard = $type === 'credit_card_statement';
    $masterTabs = \App\Http\Controllers\MasterDataController::allowedTabs(auth()->user());
    $canUpload = $operational && ($selectingCard ? $cards : $bankAccounts)->isNotEmpty();
    $uploadUrl = $operational ? route('intake.document.upload') : null;
@endphp

<x-ui.card title="Upload Dokumen" icon="statement" class="statement-upload-panel">
    <form method="post" @if($uploadUrl) action="{{ $uploadUrl }}" @endif enctype="multipart/form-data"
        data-ops-upload data-statement-upload data-operational="{{ $operational ? '1' : '0' }}"
        data-card-upload-timeout="{{ (\App\Services\Intake\CreditCardDocuments::webUploadSeconds() + 10) * 1000 }}"
        data-card-pdf-timeout="{{ (\App\Services\Intake\CreditCardDocuments::webUploadSeconds(true) + 10) * 1000 }}">
        @if($operational)
            @csrf
            <input type="hidden" name="_source_revision" value="{{ request()->attributes->get('faros.context')['revision'] ?? '' }}">
            @if($returnToInbox ?? false)<input type="hidden" name="inbox" value="1">@endif
        @endif
        <div class="statement-upload-fields">
            <div class="ops-field">
                <label for="statement-document-type">Jenis dokumen</label>
                <select id="statement-document-type" name="document_type" required>
                    @foreach($types as $value => $label)
                        <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ops-field" data-upload-kind="bank_statement" @if($selectingCard) hidden @endif>
                <div class="statement-upload-field-label">
                    <label for="statement-bank-account">Master Rekening Bank</label>
                    @if(in_array('Rekening Bank', $masterTabs, true))
                        <a class="control-link" data-premium-nav href="{{ route('workspace.show', ['module' => 'master-data', 'tab' => 'Rekening Bank']) }}">Kelola Master Rekening Bank</a>
                    @endif
                </div>
                <select id="statement-bank-account" name="bank_account_id" required @disabled($selectingCard || ! $operational || $bankAccounts->isEmpty())>
                    <option value="">Pilih rekening bank</option>
                    @foreach($bankAccounts as $account)
                        <option value="{{ $account->id }}" @selected(old('bank_account_id') == $account->id)>{{ $companies->firstWhere('id', $account->company_id)?->company_code }} · {{ $account->bank_code }} · {{ $account->readAccountNumber() ?? '••••'.$account->last_four }} · {{ $account->currency_code }}</option>
                    @endforeach
                </select>
                @include('workspace.operations.upload-bank-account', ['uploadAccounts' => $bankAccounts, 'companies' => $companies ?? collect()])
                @if($uploadAccountLimitReached ?? false)
                    <p class="control-caption">Maksimal 500 rekening ditampilkan. Pilih perusahaan di Sumber Global untuk mempersempit daftar.</p>
                @endif
            </div>
            @if($canChooseCard)
                <div class="ops-field" data-upload-kind="credit_card_statement" @unless($selectingCard) hidden @endunless>
                    <div class="statement-upload-field-label">
                        <label for="statement-credit-card">Master Kartu Kredit</label>
                        @if(in_array('Kartu Kredit', $masterTabs, true))
                            <a class="control-link" data-premium-nav href="{{ route('workspace.show', ['module' => 'master-data', 'tab' => 'Kartu Kredit']) }}">Kelola Master Kartu Kredit</a>
                        @endif
                    </div>
                    <select id="statement-credit-card" name="card_id" required @disabled(! $selectingCard || ! $operational || $cards->isEmpty())>
                        <option value="">Pilih kartu kredit</option>
                        @foreach($cards as $card)
                            <option value="{{ $card->id }}" @selected(old('card_id') == $card->id)>{{ $card->company->company_code }} · {{ $card->bank->name }} · {{ $card->name }} ••••{{ $card->last_four }} · {{ $card->currency_code }}</option>
                        @endforeach
                    </select>
                    @if($operational && $cards->isEmpty())
                        <p class="control-caption">Tidak ada kartu aktif yang dapat diunggah pada sumber dan akses ini.</p>
                    @endif
                </div>
            @endif
        </div>
        @if($canChooseCard)
            <noscript>
                <p class="control-caption">Pilih jenis dokumen:
                    @foreach($types as $value => $label)
                        <a class="control-link" href="{{ request()->fullUrlWithQuery(['document_type' => $value]) }}">{{ $label }}</a>
                    @endforeach
                </p>
            </noscript>
        @endif
        @include('workspace.operations.upload-period', [
            'uploadPeriodHidden' => $selectingCard,
            'uploadPeriodDisabled' => $selectingCard || ! $canUpload,
        ])
        <div class="ops-drop statement-upload-drop">
            <x-statements-icon name="upload" :size="30"/>
            <div>
                <label for="statement-upload-file"><strong>Pilih berkas dokumen</strong></label>
                <input id="statement-upload-file" name="file" type="file" accept="{{ $selectingCard ? '.pdf,.csv,.xlsx' : '.pdf,.csv,.xls,.xlsx' }}" required
                    aria-describedby="statement-upload-help" @disabled(! $canUpload)>
                <small id="statement-upload-help"><span data-upload-formats>{{ $selectingCard ? 'PDF, CSV, atau XLSX' : 'PDF, CSV, XLS, atau XLSX' }}</span> hingga 10 MB. Berkas diperiksa di server sebelum parsing.</small>
                <small data-card-upload-help @unless($selectingCard) hidden @endunless>Gunakan format tabular FAROS dan samarkan identitas kartu sebelum unggah.</small>
            </div>
        </div>
        @unless($operational)
            <p class="control-caption">Pilih sumber operasional untuk mengunggah dokumen.</p>
        @endunless
        <button class="control-button control-primary" type="submit" @disabled(! $canUpload)>Upload &amp; Periksa</button>
        <div data-upload-progress hidden role="status"><progress max="100" value="0"></progress><span></span></div>
        <p data-upload-feedback role="status" class="ops-note"></p>
    </form>
</x-ui.card>
