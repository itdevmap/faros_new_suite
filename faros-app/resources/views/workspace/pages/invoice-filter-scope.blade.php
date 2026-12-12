@foreach(['company_id', 'source_id', 'snapshot_id', 'environment'] as $scopeField)
    @if(isset($f[$scopeField]))
        <input type="hidden" name="{{ $scopeField }}" value="{{ $f[$scopeField] }}">
    @endif
@endforeach
