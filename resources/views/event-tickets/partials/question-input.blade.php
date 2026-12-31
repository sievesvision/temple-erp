@if($q->field_type === 'textarea')
    <textarea class="form-control" name="{{ $name }}" rows="2" maxlength="1000" {{ $q->required ? 'required' : '' }}>{{ $value }}</textarea>
@elseif($q->field_type === 'select' || $q->field_type === 'yesno')
    <select class="form-select" name="{{ $name }}" {{ $q->required ? 'required' : '' }}>
        <option value="">Choose…</option>
        @foreach($q->field_type === 'yesno' ? ['Yes', 'No'] : $q->optionList() as $opt)
            <option @selected($value === $opt)>{{ $opt }}</option>
        @endforeach
    </select>
@else
    <input class="form-control" name="{{ $name }}" value="{{ $value }}" maxlength="1000" {{ $q->required ? 'required' : '' }}>
@endif
