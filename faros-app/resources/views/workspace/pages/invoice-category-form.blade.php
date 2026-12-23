<form id="ar-list-filters" method="get">
    @foreach($f as $field => $value)
        @if(is_scalar($value) && !in_array($field, ['selected', 'per_page', 'page', 'task_id', 'case_id', 'cutoff', 'currency'], true))
            <input type="hidden" name="{{ $field }}" value="{{ $value }}">
        @endif
    @endforeach
    <input type="hidden" name="tab" value="{{ $tab }}">
    <input type="hidden" name="cutoff" value="{{ $cutoff }}">
    <input type="hidden" name="currency" value="{{ $currency }}">
</form>
