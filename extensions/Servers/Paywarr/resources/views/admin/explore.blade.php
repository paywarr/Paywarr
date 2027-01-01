{{-- Every figure on one timeline (PaywarrExplore). `day` is the day that is read, in all the charts at once. --}}
@php
    use Paymenter\Extensions\Servers\Paywarr\Admin\Report;
    $percent = fn (?int $change) => $change === null ? '—' : ($change > 0 ? '+' : '') . $change . '%';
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
        @if ($compare)<p class="i-key"><span><i></i>{{ __('This period') }}</span><span><i class="is-dash"></i>{{ __('The period before') }}</span></p>@endif
    </div>

    @if (!$on)<p class="i-card">{{ __('Counting is switched off, so days are missing from now on. Turn it on under What is counted.') }}</p>@endif

    <div class="i-many" x-data="{ day: null }">
        @foreach ($charts as $key => $one)
            <section class="i-card">{{ Report::part('chart', ['chart' => $one['chart'], 'lead' => $one['lead'], 'label' => $one['lead']['label'], 'head' => [__('When'), __('This period'), __('The period before')], 'small' => true]) }}</section>
        @endforeach
    </div>

    <div class="i-two">
        @if ($everyone)
            <section class="i-card" @if (!$people) wire:init="readPeople" @endif>
                <h2>{{ __('Whose viewing moved most') }}</h2>
                <p class="i-soft">{{ __('The last 30 days against the 30 before, those who watch less first.') }}</p>
                @if (!empty($everyone['failed']))<p>{{ __('The plays could not be read.') }}</p>
                @elseif ($everyone['rows'] === null)<p role="status">{{ __('Reading the plays…') }}</p>
                @elseif (!$everyone['rows']['compared'])<p>{{ __('Can\'t compare: not all plays of the 30 days before could be read') }}</p>
                @elseif (!$everyone['rows']['rows'])<p>{{ __('Nothing was watched in the last 30 days.') }}</p>
                @else
                    <div class="i-scroll" tabindex="0" role="region" aria-label="{{ __('Whose viewing moved most') }}"><table><thead><tr><th scope="col">{{ __('Customer') }}</th><th scope="col" class="is-wide">{{ __('8 weeks') }}</th><th scope="col" class="is-n">{{ __('Before') }}</th><th scope="col" class="is-n">{{ __('Now') }}</th><th scope="col" class="is-n">{{ __('Change') }}</th></tr></thead>
                        <tbody>@foreach ($everyone['rows']['rows'] as $row)<tr @if ($row['trend'] !== null && $row['trend'] <= -50) class="is-less" @endif><td><a href="{{ $row['url'] }}" wire:navigate>{{ $row['name'] }}</a></td><td class="is-wide"><svg class="i-spark" viewBox="0 0 {{ $row['n'] }} 100" preserveAspectRatio="none" aria-hidden="true"><path d="{{ $row['line'] }}"/></svg></td><td class="is-n">{{ $row['before'] }}</td><td class="is-n">{{ $row['now'] }}</td><td class="is-n"><b>{{ $percent($row['trend']) }}</b></td></tr>@endforeach</tbody></table></div>
                @endif
                @if ($everyone['url'])<a class="i-go" href="{{ $everyone['url'] }}" wire:navigate>{{ $everyone['rows'] ? __('See all :count', ['count' => $everyone['rows']['count']]) : __('All customers') }}</a>@endif
            </section>
        @endif
        @if ($watches){{ Report::part('busy', ['busy' => $busy]) }}@endif
    </div>

    @if ($income)
        <section class="i-card">
            <h2>{{ __('Income by product') }}</h2>
            @if ($income['chart'])
                <p class="i-key" style="margin:.4rem 0 1.4rem">@foreach ($income['legend'] as $place => $name)<span><i class="i-{{ $place }}" @if ($place === 'rest') style="background:var(--i-soft)" @endif></i>{{ $name }}</span>@endforeach</p>
                {{ Report::part('chart', ['chart' => $income['chart'], 'label' => __('Income by product'), 'head' => [__('When'), __('Received')]]) }}
            @else<p class="i-soft">{{ __('Nothing was received in this period.') }}</p>@endif
        </section>
    @endif
</div>
