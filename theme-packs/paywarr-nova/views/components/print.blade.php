@props(['src' => null])
{{-- A poster from the shop's own media server. One that can't be shown leaves an empty pane. --}}
<span class="nv-print" aria-hidden="true">@if($src)<img src="{{ $src }}" alt="" width="300" height="450" loading="lazy" decoding="async" referrerpolicy="no-referrer" onerror="this.remove()">@endif</span>
