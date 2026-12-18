@props(['kind' => 'page'])
{{-- Around a page of Paymenter's own theme. kind: auth, account or page. A design has its own.
    Livewire needs a plain element first: no @if before it. --}}
<div {{ $attributes->merge(['class' => 'pw-frame pw-frame-' . $kind]) }}>{{ $slot }}</div>
