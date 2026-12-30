@php use Paymenter\Extensions\Others\PaywarrConsole\{Figures, Person}; @endphp
<div class="c-page c-customers {{ $pane ? 'has-pane' : '' }}">
    <header class="c-head"><h1>{{ __('Customers') }}</h1>@if (\App\Admin\Resources\UserResource::canCreate())<a class="c-button is-main" href="{{ \App\Admin\Resources\UserResource::getUrl('create') }}" wire:navigate><x-filament::icon icon="ri-add-line" />{{ __('New customer') }}</a>@endif</header>
    <div class="c-filter"><label><x-filament::icon icon="ri-search-line" /><input type="search" wire:model.live.debounce.250ms="search" placeholder="{{ __('Name or email') }}" aria-label="{{ __('Find a customer') }}"></label>
        <div class="c-chips" role="group" aria-label="{{ __('Show') }}">@foreach (static::SEGMENTS as $key => $label)<button type="button" wire:click="$set('segment', '{{ $key }}')" aria-pressed="{{ $segment === $key ? 'true' : 'false' }}">{{ __($label) }} <small>{{ $counts[$key] }}</small></button>@endforeach</div></div>
    <div class="c-with-pane">
        <div class="c-list" wire:loading.class="is-busy" wire:target="search,segment">
            @if ($people->isNotEmpty())<p class="c-list-head" aria-hidden="true"><span></span><span>{{ __('Customer') }}</span><span>{{ __('Has') }}</span><span>{{ __('Monthly recurring') }}</span><span>{{ __('Standing') }}</span></p>@endif
            @forelse ($people as $row)
                @php([$word, $tone] = Person::standing($row))
                <button type="button" wire:key="p{{ $row->id }}" wire:click="show({{ $row->id }})" aria-pressed="{{ $this->open === $row->id ? 'true' : 'false' }}" style="--i: {{ $loop->index }}">
                    @include('paywarr-console::parts.face', ['user' => $row])
                    <span class="c-who"><strong>{{ $row->name ?: $row->email }}</strong><small>{{ $row->email }}</small></span>
                    <span class="c-what">@if ($mayServices){{ $row->services->pluck('product.name')->filter()->unique()->take(2)->implode(', ') ?: '—' }}@if ($soon = $row->services->min('expires_at'))<small>{{ __('renews :date', ['date' => \Carbon\Carbon::parse($soon)->translatedFormat('j M')]) }}</small>@endif @endif</span>
                    <span class="c-sum">@if ($mayServices && $row->active_count){{ implode(' + ', Figures::lines(Figures::monthly($row->services))) }}@endif</span>
                    <b class="c-word" data-tone="{{ $tone }}">{{ $word }}</b>
                </button>
            @empty
                <div class="c-empty"><x-filament::icon icon="ri-user-search-line" /><strong>{{ __('Nobody here') }}</strong><p>{{ $search !== '' ? __('No customer matches ":words".', ['words' => $search]) : __('No customer is in this group right now.') }}</p></div>
            @endforelse
            <div class="c-pages">{{ $people->links('paywarr-console::parts.pages') }}</div>
        </div>
        @if ($pane)
            <aside class="c-pane" wire:key="pane{{ $this->open }}" aria-label="{{ $pane['person']->name }}"><button type="button" class="c-pane-close" wire:click="show(null)" aria-label="{{ __('Close') }}"><x-filament::icon icon="ri-close-line" /></button>
                @include('paywarr-console::parts.head', $pane + ['full' => false])@include('paywarr-console::parts.person', $pane + ['full' => false])</aside>
        @endif
    </div>
</div>
