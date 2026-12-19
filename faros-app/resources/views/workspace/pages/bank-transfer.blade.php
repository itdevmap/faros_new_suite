<dialog id="bank-transfer" class="control-dialog bank-gl-transfer" aria-labelledby="bank-transfer-title" @if(old('kind') === 'transfer') data-bank-transfer-retry @endif>
    <h2 id="bank-transfer-title">Transfer antarbank / antarcompany</h2>
    @if(old('kind') === 'transfer' && session('control_error'))
        <p class="control-feedback error" role="alert">{{ session('control_error') }}</p>
    @endif
    @if(old('kind') === 'transfer' && $errors->any())
        <ul class="control-feedback error" role="alert">
            @foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    @endif
    @include('workspace.pages.bank-transfer-form')
</dialog>
