@props(['title', 'text' => null])
{{-- Nothing here yet: an empty bay and what to do about it. --}}
<section class="cr-well cr-blank"><div><h2 class="cr-h">{{ $title }}</h2>@if($text)<p>{{ $text }}</p>@endif</div>@if($slot->isNotEmpty())<div class="cr-row">{{ $slot }}</div>@endif</section>
