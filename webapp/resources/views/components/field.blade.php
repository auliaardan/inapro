@props(['name', 'label', 'type' => 'text', 'value' => null, 'options' => null, 'hint' => null, 'empty' => 'Not recorded', 'required' => false, 'bag' => 'default'])
@php
    $value = $type === 'password' ? null : old($name, $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value);
    $error = $errors->getBag($bag)->first($name);
    $id = 'f-'.$name;
    $aria = trim(($hint ? "$id-hint " : '').($error ? "$id-error" : ''));
    if ($options !== null && array_is_list($options)) { $options = array_combine($options, $options); }
@endphp
<div class="field @if ($type === 'textarea') wide @endif" {{ $attributes->only('data-when') }}>
  <label for="{{ $id }}">{{ $label }}@if ($required)<span class="req" aria-hidden="true"> *</span>@endif</label>
  @if ($options !== null)
    <select id="{{ $id }}" name="{{ $name }}" @required($required) @if ($error) aria-invalid="true" @endif @if ($aria) aria-describedby="{{ $aria }}" @endif {{ $attributes->except('data-when') }}>
      @if (! $required || $value === null)<option value="">{{ $empty }}</option>@endif
      @foreach ($options as $k => $v)<option value="{{ $k }}" @selected($value !== null && (string) $value === (string) $k)>{{ $v }}</option>@endforeach
    </select>
  @elseif ($type === 'textarea')
    <textarea id="{{ $id }}" name="{{ $name }}" rows="3" @if ($error) aria-invalid="true" @endif @if ($aria) aria-describedby="{{ $aria }}" @endif {{ $attributes->except('data-when') }}>{{ $value }}</textarea>
  @else
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" value="{{ $value }}" @required($required) @if ($error) aria-invalid="true" @endif @if ($aria) aria-describedby="{{ $aria }}" @endif {{ $attributes->except('data-when') }}>
  @endif
  @if ($hint)<small id="{{ $id }}-hint">{{ $hint }}</small>@endif
  @if ($error)<small id="{{ $id }}-error" class="error">{{ $error }}</small>@endif
</div>
