@php
    $value = old($field, $lead?->{$field} ?? ($default ?? ''));
    $value = is_scalar($value) ? (string) $value : '';
    $required = $required ?? false;
@endphp

<div class="col-md-6">
    <div class="form-group">
        <label class="form-label" for="lead-{{ $field }}">{{ $label }}{{ $required ? ' (wajib)' : '' }}</label>
        @if (isset($options))
            <select id="lead-{{ $field }}" name="{{ $field }}" @class(['form-select', 'is-invalid' => $errors->has($field)])
                    @required($required) @error($field) aria-invalid="true" aria-describedby="error-{{ $field }}" @enderror>
                <option value="">{{ $required ? 'Pilih salah satu' : 'Tidak dipilih' }}</option>
                @foreach ($options as $optionValue => $optionLabel)
                    <option value="{{ $optionValue }}" @selected($value === (string) $optionValue)>{{ $optionLabel }}</option>
                @endforeach
            </select>
        @else
            <input id="lead-{{ $field }}" name="{{ $field }}" type="{{ $type ?? 'text' }}" value="{{ $value }}"
                   @class(['form-control', 'is-invalid' => $errors->has($field)]) maxlength="{{ $maxLength }}" @isset($inputMode) inputmode="{{ $inputMode }}" @endisset
                   @required($required) @error($field) aria-invalid="true" aria-describedby="error-{{ $field }}" @enderror>
        @endif
        @error($field)
            <p class="invalid-feedback mb-0" id="error-{{ $field }}">{{ $message }}</p>
        @enderror
    </div>
</div>
