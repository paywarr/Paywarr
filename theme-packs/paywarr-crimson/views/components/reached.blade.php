@props(['steps'])
{{-- How far a request is: a block for each step, and the step it is at in words. Only what a service has said (RequestSteps); a step nobody reported is hatched. --}}
<span class="cr-blocks" style="--cr-c: {{ count($steps) }}" role="img" aria-label="{{ (require base_path('themes/paywarr/data/media-words.php'))['steps']($steps) }}">@foreach($steps as $step)<i data-state="{{ $step['state'] }}" @if($step['percent'] !== null) style="--cr-p: {{ $step['percent'] }}%" @endif></i>@endforeach</span>
