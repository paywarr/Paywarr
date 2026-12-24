@php use Paymenter\Extensions\Others\PaywarrConsole\Directory;
    $words = ['on' => [__('On'), 'good'], 'off' => [__('Off'), 'calm'], 'part' => [__('Not finished'), 'warn'], 'new' => [__('Not set up'), 'calm']]; @endphp
<div class="c-page c-hub">
    <header class="c-head"><div><h1>{{ __('Integration Center') }}</h1><p>{{ __('What Paywarr works with, and what is turned on.') }}</p></div>
        <dl class="c-tally"><div data-tone="good"><dd>{{ $on }}</dd><dt>{{ __('Turned on') }}</dt></div><div @if ($attention) data-tone="warn" @endif><dd>{{ $attention }}</dd><dt>{{ __('Need a look') }}</dt></div><div><dd>{{ $free }}</dd><dt>{{ __('Ready to set up') }}</dt></div></dl></header>
    <div class="c-chips" role="group" aria-label="{{ __('Show') }}"><button type="button" wire:click="$set('group', 'all')" aria-pressed="{{ $group === 'all' ? 'true' : 'false' }}">{{ __('Everything') }}</button>@foreach (Directory::GROUPS as $key => $label)@if ($counts[$key] ?? 0)<button type="button" wire:click="$set('group', '{{ $key }}')" aria-pressed="{{ $group === $key ? 'true' : 'false' }}">{{ __($label) }} <small>{{ $counts[$key] }}</small></button>@endif @endforeach</div>
    @foreach (Directory::GROUPS as $key => $label)
        @if ($items->has($key))
            <section class="c-hub-group" data-group="{{ $key }}"><h2>{{ __($label) }}</h2><ul>
                @foreach ($items[$key]->sortBy(fn ($item) => [array_search($item['state'], ['on', 'part', 'off', 'new']), $item['name']]) as $item)
                    <li wire:key="{{ $item['id'] }}" data-state="{{ $item['state'] }}"><span class="c-hub-icon"><x-filament::icon :icon="$item['icon']" /></span>
                        <div><h3>{{ $item['name'] }}</h3><p>{{ $item['about'] }}</p>@if ($item['note'])<p class="c-hub-note" @if ($item['alarm']) data-tone="warn" @endif>{{ $item['note'] }}</p>@endif
                            @isset($tests[$item['id']])<p class="c-test" data-tone="{{ $tests[$item['id']]['ok'] ? 'good' : 'bad' }}" role="status"><x-filament::icon :icon="$tests[$item['id']]['ok'] ? 'ri-check-line' : 'ri-close-line'" /><span>{{ $tests[$item['id']]['text'] }}@if (!$tests[$item['id']]['ok'] && str_starts_with($item['id'], 'server:') && ($place = Directory::place($tests[$item['id']]['text']))) <a href="{{ $place }}" wire:navigate>{{ __('Open those settings') }}</a>@endif</span></p>@endisset</div>
                        <b class="c-word" data-tone="{{ $words[$item['state']][1] }}">{{ $words[$item['state']][0] }}</b>
                        <p class="c-hub-do">
                            @if ($item['toggle'])<button type="button" class="c-switch" role="switch" aria-checked="{{ $item['state'] === 'on' ? 'true' : 'false' }}" aria-label="{{ $item['name'] }}" wire:click="toggle('{{ $item['id'] }}')" wire:confirm="{{ $item['state'] === 'on' ? __('Turn :name off? Its settings are kept.', ['name' => $item['name']]) : __('Turn :name on?', ['name' => $item['name']]) }}"><i></i></button>@endif
                            @if ($item['test'])<button type="button" class="c-button" wire:click="test('{{ $item['id'] }}')" wire:loading.attr="disabled" wire:target="test('{{ $item['id'] }}')"><span wire:loading.remove wire:target="test('{{ $item['id'] }}')">{{ __('Test') }}</span><span wire:loading wire:target="test('{{ $item['id'] }}')">{{ __('Testing…') }}</span><span class="c-sr"> {{ $item['name'] }}</span></button>@endif
                            <a class="c-button" href="{{ $item['url'] }}" wire:navigate>{{ $item['state'] === 'new' ? __('Set up') : __('Settings') }}<span class="c-sr"> {{ $item['name'] }}</span></a></p></li>
                @endforeach</ul></section>
        @endif
    @endforeach
</div>
