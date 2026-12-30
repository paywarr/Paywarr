@props(['kind', 'what' => '', 'at' => null, 'url' => null])
{{-- What to say instead of a figure that is not there. kind: loading, empty, old (the last good answer, from "at"), away (a service does not answer),
    partial (not everything could be read), none (no service gives it here) or unsupported (this service cannot). Never a zero. --}}
@php(require base_path('themes/paywarr/data/texts.php'))
@if($kind && $kind !== 'ready')
<p {{ $attributes->merge(['class' => 'pw-state', 'data-state' => $kind]) }} @if($kind === 'loading') aria-busy="true" @endif role="status">
    <span>{{ __("paywarr-theme::overview.state.$kind", ['what' => $what, 'when' => $at ? now()->setTimestamp((int) $at)->diffForHumans() : '']) }}</span>
    @if($url)<a href="{{ $url[1] }}">{{ $url[0] }}</a>@endif
</p>
@endif
