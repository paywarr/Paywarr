{{-- Nine tiles that stand for a wall of things to watch. Decoration only. --}}
<div {{ $attributes->merge(['class' => 'bn-blocks']) }} aria-hidden="true">@foreach(range(1, 7) as $tile)<i></i>@endforeach</div>
