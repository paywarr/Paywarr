<div class="c-stand" data-tone="{{ $stand['tone'] }}"><span class="c-hub-icon"><x-filament::icon :icon="$stand['icon']" /></span>
    <div role="status"><strong>{{ $stand['title'] }}</strong><p>{{ $stand['text'] }}</p></div>
    @if ($stand['test'])<button type="button" class="c-button" wire:click="ask" wire:loading.attr="disabled" wire:target="ask, look"><span wire:loading.remove wire:target="ask, look">{{ __('Test') }}</span><span wire:loading wire:target="ask, look">{{ __('Testing…') }}</span></button>@endif
    @if ($stand['lines'])<ul>@foreach ($stand['lines'] as [$icon, $words, $url])<li><x-filament::icon :icon="$icon" />@if ($url)<a href="{{ $url }}" wire:navigate>{{ $words }}</a>@else{{ $words }}@endif</li>@endforeach</ul>@endif</div>
