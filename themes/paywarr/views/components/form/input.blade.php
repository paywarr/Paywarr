{{-- Paymenter's field: same props and classes. What is wrong is tied to the field, and a password can be shown, says what it has to be
    and tells a password manager whether it is a new one. --}}
@props(['name', 'label' => null, 'required' => false, 'divClass' => null, 'class' => null,'placeholder' => null, 'id' => null, 'type' => null, 'hideRequiredIndicator' => false, 'dirty' => false, 'hint' => null])
@php
    $id ??= $name;
    $secret = $type === 'password';
    $fill = $attributes->get('autocomplete') ?? ($secret ? match ($name) {
        'password', 'password_confirm', 'password_confirmation' => 'new-password',
        'current_password' => 'current-password',
        default => null,
    } : null);
    if ($name === 'password' && $fill === 'new-password') {
        $hint ??= __('At least 8 characters');
    }
    $about = trim(($hint ? "$id-hint " : '') . ($errors->has($name) ? "$id-error" : ''));
@endphp
<fieldset class="flex flex-col w-full {{ $divClass ?? '' }}">
    @if ($label)
        <label for="{{ $id }}" class="mb-1 text-sm text-primary-100">
            {{ $label }}
            @if ($required && !$hideRequiredIndicator)
                <span class="text-red-500">*</span>
            @endif
        </label>
    @endif
    @if ($secret)
    <div class="relative" x-data="{ shown: false }">
    @endif
    <input type="{{ $type ?? 'text' }}" id="{{ $id }}" name="{{ $name }}"
        class="block w-full text-sm text-base bg-background-secondary border border-neutral rounded-md shadow-sm focus:outline-none transition-all duration-300 ease-in-out disabled:bg-background-secondary/50 disabled:cursor-not-allowed {{ $class ?? '' }} @if ($type !== 'color') px-2.5 py-2.5 @endif"
        placeholder="{{ $placeholder ?? ($label ?? '') }}"
        @if ($secret) x-bind:type="shown ? 'text' : 'password'" style="padding-inline-end:3rem" @endif
        @if ($fill) autocomplete="{{ $fill }}" @endif
        @if ($about) aria-describedby="{{ $about }}" @endif
        @error($name) aria-invalid="true" @enderror
        @if ($dirty && isset($attributes['wire:model'])) wire:dirty.class="!border-yellow-600" @endif
        {{ $attributes->except(['placeholder', 'label', 'id', 'name', 'type', 'class', 'divClass', 'required', 'hideRequiredIndicator', 'dirty', 'autocomplete']) }} @required($required) />
    @if ($secret)
        <button type="button" x-cloak x-on:click="shown = !shown" x-bind:aria-pressed="shown" aria-label="{{ __('Show password') }}" aria-controls="{{ $id }}"
            class="absolute inset-y-0 end-0 flex items-center justify-center w-11 rounded-md cursor-pointer" style="min-height:0">
            <x-ri-eye-line x-show="!shown" class="size-5" aria-hidden="true" />
            <x-ri-eye-off-line x-show="shown" class="size-5" aria-hidden="true" />
        </button>
    </div>
    @endif
    @if ($hint)
        <p id="{{ $id }}-hint" class="text-xs mt-1">{{ $hint }}</p>
    @endif
    @error($name)
        <p id="{{ $id }}-error" role="alert" class="text-red-500 text-xs">{{ $message }}</p>
    @enderror
</fieldset>
