@foreach ($fields as $name => $field)
    @php
        $type = $field['type'] ?? 'text';
        $value = old($name, $field['value'] ?? null);
        $value = is_scalar($value) ? (string) $value : '';
    @endphp
    <div class="{{ $field['class'] ?? 'col-md-6' }}">
        <label class="form-label" for="{{ $name }}">{{ $field['label'] }}</label>
        @if ($type === 'select')
            <select id="{{ $name }}" name="{{ $name }}" @class(['form-select', 'is-invalid' => $errors->has($name)])
                    @required($field['required'] ?? false) @error($name) aria-describedby="{{ $name }}-error" @enderror>
                <option value="">{{ $field['empty'] ?? 'Pilih' }}</option>
                @foreach ($field['options'] as $key => $label)
                    <option value="{{ $key }}" @selected((string) $key === $value)>{{ $label }}</option>
                @endforeach
            </select>
        @elseif ($type === 'textarea')
            <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ $field['rows'] ?? 4 }}" @class(['form-control', 'is-invalid' => $errors->has($name)])
                      @error($name) aria-describedby="{{ $name }}-error" @enderror>{{ $value }}</textarea>
        @else
            <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" @class(['form-control', 'is-invalid' => $errors->has($name)])
                   @if ($type !== 'file') value="{{ $value }}" @endif
                   @required($field['required'] ?? false) @error($name) aria-describedby="{{ $name }}-error" @enderror>
        @endif
        @error($name)
            <div class="invalid-feedback" id="{{ $name }}-error">{{ $message }}</div>
        @enderror
    </div>
@endforeach
