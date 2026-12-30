@props(['steps'])
{{-- How far a request is: a channel with a lock for each step. Only what a service has said (RequestSteps); a step nobody reported is hatched. --}}
<span class="nv-channel" role="img" aria-label="{{ (require base_path('themes/paywarr/data/media-words.php'))['steps']($steps) }}">@foreach($steps as $step)<i data-state="{{ $step['state'] }}" @if($step['percent'] !== null) style="--nv-p: {{ $step['percent'] }}%" @endif></i>@endforeach</span>
