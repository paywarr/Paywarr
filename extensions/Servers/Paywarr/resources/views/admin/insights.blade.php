{{-- The chosen figure, large, and what stands behind it. The page's heading is the conclusion (PaywarrInsights::said). --}}
@php
    use Paymenter\Extensions\Servers\Paywarr\Admin\Report;
    $percent = fn (?int $change) => $change === null ? '—' : ($change > 0 ? '+' : '') . $change . '%';
    $weekdays = array_map(fn ($day) => \Carbon\Carbon::parse('2024-01-01')->addDays($day)->translatedFormat('D'), range(0, 6));
@endphp
<div class="pw-in">
    <div class="i-bar">
        {{ Report::part('period', ['periods' => [30 => __('30 days'), 90 => __('90 days'), 365 => __('12 months')], 'chosen' => $days, 'call' => 'period']) }}
        @if (count($currencies) > 1)
            <label>{{ __('Currency') }} <select wire:model.live="currency">@foreach ($currencies as $code)<option value="{{ $code }}" @selected($code === $currency)>{{ $code }}</option>@endforeach</select></label>
        @endif
        @if (count($servers) > 1)
            <label>{{ __('Media server') }} <select wire:model.live="server"><option value="">{{ __('All') }}</option>@foreach ($servers as $id => $name)<option value="{{ $id }}" @selected($id === $server)>{{ $name }}</option>@endforeach</select></label>
        @endif
        <label><input type="checkbox" wire:model.live="compare"> {{ __('Compare with the period before') }}</label>
        @if ($waiting)<a class="i-go" style="margin-inline-start:auto" href="{{ route('filament.admin.pages.waiting') }}" wire:navigate>{{ __('Needs a person') }}: {{ $waiting }}</a>@endif
    </div>

    @if (!$on)<p class="i-card">{{ __('Counting is switched off, so days are missing from now on. Turn it on under What is counted.') }}</p>@endif

    @if ($chart)
        <section class="i-card i-stage">
            {{ Report::part('tabs', ['tabs' => $cards, 'chosen' => $figure, 'call' => 'show', 'label' => __('Figure')]) }}
            {{ Report::part('chart', ['chart' => $chart, 'label' => $chart['label'], 'head' => [__('When'), __('This period'), __('The period before')], 'open' => $chart['opens'] ? 'open' : null, 'chosen' => $opened['day'] ?? null]) }}
            <div class="i-foot"><p class="i-soft">{{ __($chart['means']) }}@if ($chart['opens']) {{ __('Press a bar to see what it is made of.') }}@endif</p>@if ($chart['more'])<a class="i-go" href="{{ $chart['more'][0] }}" wire:navigate>{{ __($chart['more'][1]) }}</a>@endif</div>
            @if ($opened)
                <div class="i-drill" aria-live="polite">
                    <h3>{{ $opened['title'] }}</h3>
                    @if ($opened['rows'])<ul class="i-rows">@foreach ($opened['rows'] as $row)<li><span><i class="i-dot i-{{ $row['place'] ?? 'rest' }}"></i>{{ $row['name'] }}</span><b>{{ $row['value'] }}</b></li>@endforeach</ul>
                    @else<p class="i-soft">{{ __('Nothing here.') }}</p>@endif
                </div>
            @endif
        </section>
    @endif

    <div class="i-two">
        <div class="i-col">
        @if ($products)
            <section class="i-card">
                <h2>{{ __('Where the money comes from') }}</h2>
                @if ($products['rows'])
                    <p class="i-whole" role="img" aria-label="{{ __('Share of what was received, by product') }}">@foreach ($products['rows'] as $row)@if ($row['total'] > 0)<i class="i-{{ $row['place'] ?? 'rest' }}" style="flex:{{ round($row['total'], 2) }}"></i>@endif @endforeach</p>
                    <div class="i-scroll" tabindex="0" role="region" aria-label="{{ __('Where the money comes from') }}"><table><thead><tr><th scope="col">{{ __('Product') }}</th><th scope="col" class="is-n">{{ __('Received') }}</th><th scope="col" class="is-n">{{ __('Share') }}</th><th scope="col" class="is-n">{{ __('Change') }}</th></tr></thead>
                        <tbody>@foreach ($products['rows'] as $row)<tr><td><i class="i-dot i-{{ $row['place'] ?? 'rest' }}"></i>{{ $row['name'] }}</td><td class="is-n">{{ $row['value'] }}</td><td class="is-n">{{ $row['share'] === null ? '—' : $row['share'] . '%' }}</td><td class="is-n">{{ $percent($row['change']) }}</td></tr>@endforeach</tbody></table></div>
                    <p class="i-soft">{{ __(':total received, less refunds. A payment for several products is shared by their price.', ['total' => $products['total']]) }}</p>
                @else
                    <p class="i-soft">{{ __('Nothing was received in this period.') }}</p>
                @endif
            </section>
        @endif
        @if ($less)
            <section class="i-card" @if (!$people) wire:init="readPeople" @endif>
                <h2>{{ __('Watching much less than before') }}</h2>
                <p class="i-soft">{{ __('Paying customers who watched an hour or more in the 30 days before, and half or less in the last 30. They may be about to stop.') }}</p>
                @if (!empty($less['failed']))<p>{{ __('The plays could not be read.') }}</p>
                @elseif (!isset($less['rows']))<p role="status">{{ __('Reading the plays…') }}</p>
                @elseif (!$less['compared'])<p>{{ __('Can\'t compare: not all plays of the 30 days before could be read') }}</p>
                @elseif (!$less['rows'])<p>{{ __('Nobody: everyone watches about as much as before') }}</p>
                @else
                    <div class="i-scroll" tabindex="0" role="region" aria-label="{{ __('Watching much less than before') }}"><table><thead><tr><th scope="col">{{ __('Customer') }}</th><th scope="col" class="is-wide">{{ __('8 weeks') }}</th><th scope="col" class="is-n">{{ __('Before') }}</th><th scope="col" class="is-n">{{ __('Now') }}</th><th scope="col" class="is-n">{{ __('Change') }}</th></tr></thead>
                        <tbody>@foreach (array_slice($less['rows'], 0, 5) as $row)<tr class="is-less"><td><a href="{{ $row['url'] }}" wire:navigate>{{ $row['name'] }}</a></td><td class="is-wide"><svg class="i-spark" viewBox="0 0 {{ $row['n'] }} 100" preserveAspectRatio="none" aria-hidden="true"><path d="{{ $row['line'] }}"/></svg></td><td class="is-n">{{ $row['before'] }}</td><td class="is-n">{{ $row['now'] }}</td><td class="is-n"><b>{{ $percent($row['trend']) }}</b></td></tr>@endforeach</tbody></table></div>
                @endif
                <a class="i-go" href="{{ $less['url'] }}" wire:navigate>{{ count($less['rows'] ?? []) > 5 ? __('See all :count', ['count' => $less['count']]) : __('See rankings and trends') }}</a>
            </section>
        @endif
        @if ($steps)
            <section class="i-card">
                <h2>{{ __('Requests now') }}</h2>
                <p class="i-soft">{{ __('Read :when.', ['when' => \Carbon\Carbon::createFromTimestamp($steps['at'])->diffForHumans()]) }}</p>
                @if (count($steps) === 2)<p>{{ __('Nothing is asked for.') }}</p>@endif
                <ul class="i-rows">@foreach ($stages as $key => $name)@if (!empty($steps[$key]))<li><span>{{ __($name) }}</span><b>{{ $steps[$key] }}</b></li>@endif @endforeach</ul>
                @if (\Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrMediaOperations::canAccess())<a class="i-go" href="{{ \Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrMediaOperations::getUrl() }}" wire:navigate>{{ __('See the requests') }}</a>@endif
            </section>
        @endif
        </div>
        <div class="i-col">
        @if ($months !== null)
            <section class="i-card">
                <h2>{{ $months['said'] }}</h2>
                <p class="i-soft">{{ __('Customers with an active subscription on the first of each month and the next.') }}</p>
                @if ($months['chart']){{ Report::part('chart', ['chart' => $months['chart'], 'label' => __('Who stayed, came and left'), 'head' => [__('Month'), __('Came'), __('Left')], 'small' => true]) }}
                @else<p>{{ __('The first month shows when two firsts of a month have been counted. Earlier months are not guessed.') }}</p>@endif
            </section>
        @endif
        @if ($methods !== null)
            <section class="i-card">
                <h2>{{ __('How people paid') }}</h2>
                @if ($methods)
                    @php $most = max(0.01, ...array_column($methods, 'total')); @endphp
                    <ul class="i-meters">@foreach ($methods as $method)<li><p><span>{{ $method['name'] ?? __('No gateway: entered by hand') }}</span><span>{{ $method['value'] }}</span></p><i style="--v:{{ round(max(0, $method['total']) / $most, 4) }}"></i></li>@endforeach</ul>
                @else<p class="i-soft">{{ __('Nothing was received in this period.') }}</p>@endif
            </section>
        @endif
        @if ($expected)
            <section class="i-card">
                <h2>{{ __('Expected in the next 30 days') }}</h2>
                <p class="i-soft">{{ __(':total from subscriptions that renew. Not promised: customers can still leave.', ['total' => $expected['total']]) }}</p>
                {{ Report::part('chart', ['chart' => $expected['chart'], 'label' => __('Expected in the next 30 days'), 'head' => [__('When'), __('Expected')], 'small' => true]) }}
            </section>
        @endif
        @if ($watches)
            <section class="i-card">
                <h2>{{ __('When the servers are busy') }}</h2>
                @if ($busy && $busy['since'])
                    @php $most = max(0.01, ...array_map(fn ($row) => max(array_map(floatval(...), $row)), array_values($busy['grid']))); @endphp
                    <p class="i-soft">{{ __('Hours watched since :day, by when the play began.', ['day' => \Carbon\Carbon::createFromTimestamp($busy['since'], config('app.timezone'))->translatedFormat('j M')]) }} @if (!$busy['whole']){{ __('Only the latest 3,000 plays are read.') }}@endif {{ __('Striped: fewer than five people.') }}</p>
                    <div class="i-busy" role="img" aria-label="{{ __('Hours watched by weekday and time of day') }}"><span></span>@foreach (range(0, 21, 3) as $hour)<span>{{ sprintf('%02d', $hour) }}</span>@endforeach
                        @foreach ($busy['grid'] as $weekday => $row)<span>{{ $weekdays[$weekday - 1] }}</span>@foreach ($row as $part => $hours)<i @if ($hours === null) data-few @else style="--v:{{ round($hours / $most, 3) }}" @endif title="{{ $weekdays[$weekday - 1] }} {{ sprintf('%02d–%02d', $part * 3, $part * 3 + 3) }}: {{ $hours === null ? __('fewer than five people') : __(':count h', ['count' => number_format($hours, 1)]) }}"></i>@endforeach @endforeach
                    </div>
                @else
                    <p class="i-soft">{{ $busy ? __('Nothing was watched in the last 30 days.') : __('Not read yet. It is read within the hour.') }}</p>
                @endif
            </section>
        @endif
        </div>
    </div>

    @if ($needs)
        <section class="i-card">
            <h2>{{ __('Needs a person') }}</h2>
            <ul class="i-rows">@foreach ($needs as $item)<li><div><b>{{ $item['title'] }}</b><br><span class="i-soft">{{ $item['text'] }}</span></div><a class="i-go" href="{{ $item['url'] }}" wire:navigate>{{ $item['action'] }}</a></li>@endforeach</ul>
        </section>
    @endif

    <section class="i-card">
        <h2>{{ __('Where the numbers come from') }}</h2>
        <p class="i-soft">{{ __('Totals for each day, kept for :years years. A day nobody could count is a gap, not a zero.', ['years' => $years]) }}</p>
        <div class="i-scroll" tabindex="0" role="region" aria-label="{{ __('Where the numbers come from') }}"><table><thead><tr><th scope="col">{{ __('Figure') }}</th><th scope="col">{{ __('Comes from') }}</th><th scope="col">{{ __('Goes back to') }}</th><th scope="col">{{ __('Last day') }}</th></tr></thead>
            <tbody>@foreach ($record as [$name, $source, $first, $last])<tr><td>{{ __($name) }}</td><td>{{ $source }}</td><td>{{ $first }}</td><td>{{ $last }}</td></tr>@endforeach</tbody></table></div>
    </section>
</div>
