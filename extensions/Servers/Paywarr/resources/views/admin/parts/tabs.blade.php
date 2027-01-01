{{-- The figures, and which one the chart below shows. $tabs key => label, value, change (percent or null), note; $call the page's method. --}}
<div class="i-tabs" data-n="{{ count($tabs) }}" role="group" aria-label="{{ $label }}">
    @foreach ($tabs as $key => $tab)
        <button type="button" wire:click="{{ $call }}({{ \Illuminate\Support\Js::from((string) $key) }})" aria-pressed="{{ (string) $key === (string) $chosen ? 'true' : 'false' }}">
            <span>{{ $tab['label'] }}</span><strong>{{ $tab['value'] }}</strong>
            @if ($tab['note'] ?? null)<small>{{ $tab['note'] }}</small>
            @elseif (($tab['change'] ?? null) !== null)<small @if ($tab['change'] && !($tab['plain'] ?? false)) class="{{ $tab['change'] < 0 ? 'is-down' : 'is-up' }}" @endif>{{ $tab['change'] === 0 ? __('The same as before') : ($tab['change'] < 0 ? __(':count% less', ['count' => number_format(-$tab['change'])]) : __(':count% more', ['count' => number_format($tab['change'])])) }}</small>@endif
        </button>
    @endforeach
</div>
