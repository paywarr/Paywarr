{{-- A link from a mail that does not check out. --}}
<div class="container mt-14" style="max-width:40rem"@if (!empty($reason)) data-verify-link="{{ $reason }}"@endif><h1 style="font-size:1.6rem;font-weight:800;margin-bottom:.6rem">{{ $title }}</h1>
    <p style="opacity:.85;margin-bottom:1rem">{{ $message }}</p>
    <a href="{{ $url }}" class="bg-primary text-white font-semibold rounded-lg px-4 py-2">{{ $label }}</a>
</div>
