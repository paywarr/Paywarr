<div class="c-page c-hub">
    @php
        use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Integrations; use Paymenter\Extensions\Others\PaywarrConsole\Directory;
        $words = ['off' => [__('Off'), 'calm'], 'part' => [__('Not finished'), 'warn']];
    @endphp
    <header class="c-head"><div><h1>{{ __('Integration Center') }}</h1><p>{{ __('What Paywarr works with, and how it is doing.') }}</p></div>
        <div class="c-do"><a class="c-button is-main" href="{{ Integrations::getUrl(['add' => 1]) }}" wire:navigate><x-filament::icon icon="ri-add-line" />{{ __('Add integration') }}</a></div></header>
    <dl class="c-tally"><div><dd>{{ $on }}</dd><dt>{{ __('Turned on') }}</dt></div><div @if ($attention) data-tone="warn" @endif><dd>{{ $attention }}</dd><dt>{{ __('Need a look') }}</dt></div><div><dd>{{ $unknown }}</dd><dt>{{ __('Unknown') }}</dt></div><div><dd>{{ $off }}</dd><dt>{{ __('Turned off') }}</dt></div></dl>
    <div class="c-chips" role="group" aria-label="{{ __('Show') }}"><button type="button" wire:click="$set('group', 'all')" aria-pressed="{{ $group === 'all' ? 'true' : 'false' }}">{{ __('Everything') }}</button>@foreach (Directory::GROUPS as $key => $label)@if ($counts[$key] ?? 0)<button type="button" wire:click="$set('group', '{{ $key }}')" aria-pressed="{{ $group === $key ? 'true' : 'false' }}">{{ __($label) }} <small>{{ $counts[$key] }}</small></button>@endif @endforeach</div>
    @forelse (collect(Directory::GROUPS)->intersectByKeys($items) as $key => $label)
        <section class="c-links-group" data-group="{{ $key }}"><h2>{{ __($label) }}</h2><ul>
            @foreach ($items[$key]->sortBy(fn ($item) => [array_search($item['state'], ['on', 'part', 'off']), $item['name']]) as $item)
                @php
                    $test = $tests[$item['id']] ?? null; $standing = $item['state'] === 'on' ? $item['standing'] : null; $now = $standing['state'] ?? null;
                    [$word, $tone] = $item['state'] !== 'on' ? $words[$item['state']] : match ($now) { 'error' => [__('No answer'), 'bad'], 'look' => [__('Look'), 'warn'], 'unknown' => [__('Unknown'), 'calm'], 'good' => [__('Works'), 'good'], default => [__('On'), 'calm'] };
                    $says = $test['text'] ?? (in_array($now, ['error', 'look', 'unknown'], true) ? $standing['says'] : null); $said = $test ? ($test['ok'] ? 'good' : ($now === 'unknown' ? 'calm' : 'bad')) : $tone;
                    $kind = strtok($item['id'], ':'); $own = substr($item['id'], strlen($kind) + 1);
                @endphp
                <li wire:key="{{ $item['id'] }}" data-state="{{ $item['state'] }}"><span class="c-hub-icon"><x-filament::icon :icon="$item['icon']" /></span>
                    <div class="c-link-what"><h3><a href="{{ $item['url'] }}" wire:navigate>{{ $item['name'] }}</a>@if ($item['default'])<b class="c-word">{{ __('Default') }}</b>@endif</h3><p>{{ $item['about'] }}@if ($item['uses'] && $kind === 'server') · {{ trans_choice('{1} One product|[2,*] :count products', $item['uses']) }}@endif</p>@if ($item['note'])<p class="c-hub-note" @if ($item['alarm']) data-tone="warn" @endif>{{ $item['note'] }}</p>@endif</div>
                    <div class="c-link-how"><b class="c-word" data-tone="{{ $tone }}">{{ $word }}</b>@if ($standing && $standing['at'])<small>{{ __('Asked :when', ['when' => \Illuminate\Support\Carbon::createFromTimestamp($standing['at'])->diffForHumans()]) }}</small>@elseif ($item['uses'] && !str_starts_with($item['id'], 'server:'))<small>{{ trans_choice('{1} Used in one place|[2,*] Used in :count places', $item['uses']) }}</small>@endif</div>
                    <div class="c-link-do">
                        @if ($item['toggle'])<button type="button" class="c-switch" role="switch" aria-checked="{{ $item['state'] === 'off' ? 'false' : 'true' }}" aria-label="{{ $item['name'] }}" wire:click="toggle('{{ $item['id'] }}')" @if ($item['state'] !== 'off') wire:confirm="{{ __('Turn :name off? Its settings are kept.', ['name' => $item['name']]) }}" @endif><i></i></button>@endif
                        @if ($item['test'])<button type="button" class="c-button" wire:click="test('{{ $item['id'] }}')" wire:loading.attr="disabled" wire:target="test('{{ $item['id'] }}')"><span wire:loading.remove wire:target="test('{{ $item['id'] }}')">{{ __('Test') }}</span><span wire:loading wire:target="test('{{ $item['id'] }}')">{{ __('Testing…') }}</span><span class="c-sr"> {{ $item['name'] }}</span></button>@endif
                        <a class="c-button" href="{{ $item['url'] }}" wire:navigate>{{ __('Settings') }}<span class="c-sr"> {{ $item['name'] }}</span></a>
                        @if ($item['copy'])<x-paywarr-console::more :name="$item['name']">
                                <button type="button" wire:click="duplicate('{{ $own }}')"><x-filament::icon icon="ri-file-copy-line" />{{ __('Duplicate') }}</button>
                                @if ($item['choose'] && !$item['default'])<button type="button" wire:click="choose('{{ $own }}')"><x-filament::icon icon="ri-star-line" />{{ __('Make it the default') }}</button>@endif
                                <a href="{{ $item['url'] }}" wire:navigate><x-filament::icon icon="ri-links-line" />{{ __('Where it is used') }}</a>
                                <a href="{{ $item['url'] }}?action=delete" wire:navigate><x-filament::icon icon="ri-delete-bin-line" />{{ __('Delete') }}</a></x-paywarr-console::more>@endif
                    </div>
                    @if ($item['state'] === 'on' && ($playback = $item['playback']))
                        @php($message = match ($playback['state']) {
                            'denied' => __('Tracearr denied access to live playback or the account directory.'),
                            'unsupported' => __('This Tracearr version does not expose live playback or the account directory.'),
                            'unavailable' => __('Tracearr playback data could not be read.'),
                            default => ($playback['active'] === 0)
                                ? __('Tracearr reported no active playback.')
                                : __('Tracearr reported :active active streams. :unmapped could not be linked to a server account.', $playback),
                        })
                        <p class="c-test" role="status">{{ $message }} @if (isset($playback['linked'])){{ __('Paywarr media connections linked to Tracearr: :linked. Unlinked: :unlinked.', $playback) }} @endif{{ __('Asked :when', ['when' => \Illuminate\Support\Carbon::createFromTimestamp($playback['at'])->diffForHumans()]) }}</p>
                    @endif
                    @if ($says)<p class="c-test" data-tone="{{ $said }}" role="status"><x-filament::icon :icon="['good' => 'ri-check-line', 'bad' => 'ri-close-line', 'warn' => 'ri-error-warning-line'][$said] ?? 'ri-question-line'" /><span>{{ $says }}@if ($test && !$test['ok'] && $kind === 'server' && ($place = Directory::place($test['text']))) <a href="{{ $place }}" wire:navigate>{{ __('Open those settings') }}</a>@endif</span></p>@endif</li>
            @endforeach</ul></section>
    @empty
        <div class="c-start"><span class="c-hub-icon"><x-filament::icon icon="ri-plug-2-line" /></span><h2>{{ __('Nothing is connected yet') }}</h2><p>{{ __('Start with the media server your customers pay for. Requests, statistics and Discord can follow later.') }}</p><a class="c-button is-main" href="{{ Integrations::getUrl(['add' => 1]) }}" wire:navigate><x-filament::icon icon="ri-add-line" />{{ __('Add integration') }}</a></div>
    @endforelse
</div>
