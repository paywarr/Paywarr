@props(['stage'])
{{-- Asked, on its way, ready. Beside words that say the same; a refused one has no way. --}}
@if($stage)<span class="cr-way3" aria-hidden="true">@for($i = 1; $i <= 3; $i++)@if($i > 1)<b @class(['cr-on' => $i === $stage]) style="--cr-f: {{ $i <= $stage ? 1 : 0 }}"></b>@endif<i @class(['cr-in' => $i < $stage || $stage === 3, 'cr-now' => $i === $stage && $stage < 3])></i>@endfor</span>@endif
