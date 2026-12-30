@props(['title', 'text' => ''])
{{-- Nothing here yet: a new moon and the way on. --}}
<div class="mr-blank"><x-moon /><h2>{{ $title }}</h2>@if($text)<p>{{ $text }}</p>@endif{{ $slot }}</div>
