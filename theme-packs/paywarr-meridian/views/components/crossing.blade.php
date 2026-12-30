@props(['steps'])
{{-- How far a request is: a light that crosses a meridian for each step. Only what a service has said (RequestSteps); a stretch nobody reported is dotted. --}}
@php($places = ['asked' => 0, 'approved' => 1, 'handled' => 2, 'download' => 3, 'import' => 4, 'ready' => 5])
@php($here = collect($steps)->filter(fn ($step) => in_array($step['state'], ['now', 'failed'], true))->last() ?? collect($steps)->filter(fn ($step) => $step['state'] === 'done')->last())
@php($at = $places[$here['key']] ?? 0)
@php($told = collect($steps)->filter(fn ($step) => $step['state'] !== 'unknown' && ($places[$step['key']] ?? 0) <= $at)->count() === $at + 1)
<span @class(['mr-cross', 'is-dotted' => !$told, 'is-failed' => $here['state'] === 'failed']) style="--at: {{ min(5, $at + ($here['state'] === 'now' ? ($here['percent'] ?? 0) / 100 : 0)) }}" role="img" aria-label="{{ (require base_path('themes/paywarr/data/media-words.php'))['steps']($steps) }}"><i></i></span>
