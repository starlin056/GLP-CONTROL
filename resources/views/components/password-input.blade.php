@props([
    'name',
    'label',
    'autocomplete' => 'current-password',
    'autofocus' => false,
    'minlength' => null,
    'maxlength' => null,
])

@php($fieldId = 'password-field-'.str_replace('_', '-', $name))

<label class="password-label" for="{{ $fieldId }}">
    <span>{{ $label }}</span>
    <span class="password-control">
        <input
            id="{{ $fieldId }}"
            type="password"
            name="{{ $name }}"
            autocomplete="{{ $autocomplete }}"
            data-password-input
            @if ($name === 'password') data-password-primary @endif
            @if ($minlength) minlength="{{ $minlength }}" @endif
            @if ($maxlength) maxlength="{{ $maxlength }}" @endif
            required
            @if ($autofocus) autofocus @endif
        >
        <button
            type="button"
            class="password-toggle"
            data-password-toggle
            aria-controls="{{ $fieldId }}"
            aria-pressed="false"
            aria-label="Mostrar {{ strtolower($label) }}"
        >
            <span aria-hidden="true">◉</span>
            <span data-password-toggle-text>Mostrar</span>
        </button>
    </span>
</label>
