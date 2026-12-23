@php use Paymenter\Extensions\Others\PaywarrConsole\Figures; @endphp
<div class="c-page c-today">
    <header class="c-say">
        <p class="c-date">{{ now()->translatedFormat('l j F') }}</p>
        <h1>{{ $hello }}, {{ auth()->user()->first_name }}.
            @if ($money)<span>{{ __(':amount came in over :days days.', ['amount' => implode(' + ', Figures::lines($received)), 'days' => $days]) }}</span>@endif
            <span>{{ $queue ? trans_choice('{1} One thing waits for you.|[2,*] :count things wait for you.', count($queue)) : __('Nothing waits for you.') }}</span></h1>
    </header>

    {{-- What a new shop still has to do; the same as on the classic dashboard. --}}
    @if (class_exists(\Paymenter\Extensions\Servers\Paywarr\Admin\DashboardSetup::class))<div class="c-setup-next">{!! \Paymenter\Extensions\Servers\Paywarr\Admin\DashboardSetup::render() !!}</div>@endif

    @if ($money)
        <section class="c-cash" aria-label="{{ __('Money in and on its way') }}" wire:key="cash-{{ $days }}">
            <header><div><h2>{{ __('Money line') }}</h2><p>{{ __('Received until today, expected renewals after it. In :code.', ['code' => Figures::currency()]) }}</p></div>
                <div class="c-seg" role="group" aria-label="{{ __('Period') }}">@foreach ([14, 30, 90] as $span)<button type="button" wire:click="span({{ $span }})" aria-pressed="{{ $days === $span ? 'true' : 'false' }}">{{ trans_choice(':count days', $span) }}</button>@endforeach</div></header>
            <div class="c-cash-plot" role="img" aria-label="{{ __(':in received, :out expected', ['in' => implode(', ', Figures::lines($received)), 'out' => implode(', ', Figures::lines($expected))]) }}">
                @foreach ($line['bars'] as $bar)
                    <span class="is-{{ $bar['kind'] }} {{ $bar['sum'] > 0 ? '' : 'is-none' }}" style="--h: {{ round($bar['sum'] / $line['top'], 4) }}; --i: {{ $loop->index }}" title="{{ $bar['day']->translatedFormat('j M') }}: {{ Figures::money($bar['sum']) }}{{ $bar['kind'] === 'ahead' ? ' ' . __('expected') : '' }}">@if ($bar['kind'] === 'today')<em>{{ __('Today') }}</em>@endif</span>
                @endforeach
            </div>
            <p class="c-cash-axis"><span>{{ $line['bars'][0]['day']->translatedFormat('j M') }}</span><span>{{ end($line['bars'])['day']->translatedFormat('j M') }}</span></p>
            <dl>
                <div><dt>{{ __('Received') }}</dt><dd>{{ implode(' + ', Figures::lines($received)) }}@if ($change !== null)<small data-tone="{{ $change >= 0 ? 'good' : 'bad' }}">{{ $change >= 0 ? '↑' : '↓' }} {{ round(abs($change) * 100) }}%</small>@endif</dd></div>
                <div><dt>{{ __('Expected next') }}</dt><dd>{{ implode(' + ', Figures::lines($expected)) }}</dd></div>
                @if ($services)<div><dt>{{ __('Each month from subscriptions') }}</dt><dd>{{ implode(' + ', Figures::lines($monthly)) }}</dd></div>@endif
                @isset($outstanding)<div><dt>{{ __('Not paid yet') }}</dt><dd>{{ implode(' + ', Figures::lines($outstanding['total'])) }}</dd></div>@endisset
            </dl>
        </section>
    @endif

    <div class="c-split" data-c-blocks>
        <section class="c-block c-queue" data-c-block="queue">
            <h2>{{ __('Waits for you') }}</h2>
            <ol>
                @forelse ($queue as $item)
                    <li data-tone="{{ $item['tone'] }}" style="--i: {{ $loop->index }}"><x-filament::icon :icon="$item['icon']" /><div><strong>{{ $item['title'] }}</strong><p>{{ $item['text'] }}</p></div><a class="c-button" href="{{ $item['url'] }}" wire:navigate>{{ $item['action'] }}<span class="c-sr"> {{ $item['title'] }}</span></a></li>
                @empty
                    <li class="c-empty"><x-filament::icon icon="ri-checkbox-circle-line" /><div><strong>{{ __('All clear') }}</strong><p>{{ __('No late payments, open questions or failed jobs.') }}</p></div></li>
                @endforelse
            </ol>
        </section>
        <div class="c-stack">
            @if ($services)
                <section class="c-block" data-c-block="next">
                    <h2>{{ __('Renews next') }}</h2>
                    <ul class="c-next">
                        @forelse ($next as $service)
                            <li><time datetime="{{ $service->expires_at->toDateString() }}"><b>{{ $service->expires_at->translatedFormat('j') }}</b>{{ $service->expires_at->translatedFormat('M') }}</time><div><strong>{{ $service->user?->name }}</strong><p>{{ $service->product?->name }}</p></div><span>{{ Figures::money($service->price * max(1, (int) $service->quantity), $service->currency_code) }}</span></li>
                        @empty
                            <li class="c-empty"><p>{{ __('Nothing renews in the next two weeks.') }}</p></li>
                        @endforelse
                    </ul>
                    <p class="c-note">{{ trans_choice('{0} No active subscriptions|{1} One active subscription|[2,*] :count active subscriptions', $active) }}@if ($joined), {{ __(':count new', ['count' => $joined]) }}@endif</p>
                </section>
            @endif
            @if ($activity->isNotEmpty())
                <section class="c-block" data-c-block="activity">
                    <h2>{{ __('Just happened') }}</h2>
                    <ul class="c-feed">@foreach ($activity as $audit)<li><time>{{ $audit->created_at->diffForHumans(short: true) }}</time><span>{{ __(':who :did :what', ['who' => $audit->user?->name ?? __('The system'), 'did' => str_replace('_', ' ', $audit->event), 'what' => \Illuminate\Support\Str::of(class_basename($audit->auditable_type))->headline()->lower() . ' ' . $audit->auditable_id]) }}</span></li>@endforeach</ul>
                </section>
            @endif
        </div>
    </div>
    <p class="c-arrange" data-c-arrange data-queue="{{ __('Waits for you') }}" data-next="{{ __('Renews next') }}" data-activity="{{ __('Just happened') }}"><span>{{ __('Show here:') }}</span></p>
</div>
