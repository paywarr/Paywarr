@props(['steps'])
{{-- How far a request is: a stamp for each step. Only what a service has said (RequestSteps); a step nobody reported is a broken ring. --}}
<span class="em-stamps" role="img" aria-label="{{ (require base_path('themes/paywarr/data/media-words.php'))['steps']($steps) }}">@foreach($steps as $step)<i data-state="{{ $step['state'] }}" title="{{ $step['name'] }}" @if($step['percent'] !== null) style="--em-p: {{ $step['percent'] }}%" @endif>@if($step['state'] === 'done')<x-ri-check-line />@elseif($step['state'] === 'failed')<x-ri-close-line />@endif</i>@endforeach</span>
