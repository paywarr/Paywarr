@props(['src' => null, 'percent' => null])
{{-- A poster from the shop's own media server; the notch under it stands where the customer stopped. One that can't be shown leaves plain metal. --}}
<span class="jd-case" aria-hidden="true">@if($src)<img src="{{ $src }}" alt="" width="300" height="450" loading="lazy" decoding="async" referrerpolicy="no-referrer" onerror="this.remove()">@endif</span>
@if($percent !== null)<span class="jd-track" style="--jd-p: {{ (int) $percent }}%" aria-hidden="true"></span>@endif
