@props(['steps'])
{{-- How far a request is: a lamp for each step. Only what a service has said (RequestSteps); a step nobody reported is an empty frame. --}}
<span class="jd-lamps" role="img" aria-label="{{ (require base_path('themes/paywarr/data/media-words.php'))['steps']($steps) }}">@foreach($steps as $step)<i data-state="{{ $step['state'] }}" title="{{ $step['name'] }}" @if($step['percent'] !== null) style="--jd-p: {{ $step['percent'] }}%" @endif></i>@endforeach</span>
