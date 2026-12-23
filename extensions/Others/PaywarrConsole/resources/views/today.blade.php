@php use Paymenter\Extensions\Others\PaywarrConsole\{Figures, Shell}; $look = Shell::look(); @endphp
<div class="c-page c-today">
    {{-- What a new shop still has to do; the same as on the classic dashboard. --}}
    @if (class_exists(\Paymenter\Extensions\Servers\Paywarr\Admin\DashboardSetup::class))<div class="c-setup-next">{!! \Paymenter\Extensions\Servers\Paywarr\Admin\DashboardSetup::render() !!}</div>@endif
    <header class="c-hello"><h1>{{ $hello }}, {{ auth()->user()->first_name }}</h1><p>{{ now()->translatedFormat('l j F') }}</p></header>
    <div class="c-board">
        @if ($money)
            <section class="c-hero" wire:key="hero-{{ $days }}" aria-label="{{ __('Money in and on its way') }}">
                <div class="c-hero-sum"><h2>{{ trans_choice('Received in :count days', $days) }}</h2>
                    <p class="c-huge">{{ implode(' + ', Figures::lines($received)) }}</p>
                    @if ($change !== null)<p class="c-delta" data-tone="{{ $change >= 0 ? 'good' : 'bad' }}"><x-filament::icon :icon="$change >= 0 ? 'ri-arrow-right-up-line' : 'ri-arrow-right-down-line'" />{{ __(':percent% against the :days days before', ['percent' => ($change >= 0 ? '+' : '−') . round(abs($change) * 100), 'days' => $days]) }}</p>@endif</div>
                <div class="c-seg" role="group" aria-label="{{ __('Period') }}">@foreach ([14, 30, 90] as $span)<button type="button" wire:click="span({{ $span }})" aria-pressed="{{ $days === $span ? 'true' : 'false' }}">{{ trans_choice(':count days', $span) }}</button>@endforeach</div>
                <div class="c-hero-chart" role="img" aria-label="{{ __(':in received, :out expected', ['in' => implode(', ', Figures::lines($received)), 'out' => implode(', ', Figures::lines($expected))]) }}">@include('paywarr-console::parts.chart')</div>
                <p class="c-key"><span class="is-in">{{ __('Received') }}</span><span class="is-ahead">{{ __('Expected renewals') }}</span>@if ($look === 'nocturne')<span class="is-before">{{ __('The period before') }}</span>@endif</p>
            </section>
            <dl class="c-kpis"><div><dt>{{ __('Expected next') }}</dt><dd>{{ implode(' + ', Figures::lines($expected)) }}<small>{{ trans_choice('in :count days', (int) ceil($days / 2)) }}</small></dd></div>
                @if ($services)<div><dt>{{ __('Each month') }}</dt><dd>{{ implode(' + ', Figures::lines($monthly)) }}<small>{{ trans_choice('{0} no subscriptions|{1} one subscription|[2,*] :count subscriptions', $active) }}</small></dd></div>@endif
                @isset($outstanding)<div data-tone="{{ array_sum($outstanding['total']) > 0 ? 'warn' : 'calm' }}"><dt>{{ __('Not paid yet') }}</dt><dd>{{ implode(' + ', Figures::lines($outstanding['total'])) }}<small>{{ trans_choice('{0} no invoices|{1} one invoice|[2,*] :count invoices', array_sum(array_column($outstanding['buckets'], 'count'))) }}</small></dd></div>@endisset</dl>
        @endif
        <section class="c-tasks" data-c-block="queue">
            <h2>{{ __('Waits for you') }} <b>{{ count($queue) }}</b></h2>
            <ol>@forelse ($queue as $item)<li data-tone="{{ $item['tone'] }}" style="--i: {{ $loop->index }}"><x-filament::icon :icon="$item['icon']" /><div><strong>{{ $item['title'] }}</strong><p>{{ $item['text'] }}</p></div><a class="c-button" href="{{ $item['url'] }}" wire:navigate>{{ $item['action'] }}<span class="c-sr"> {{ $item['title'] }}</span></a></li>@empty<li class="c-empty"><x-filament::icon icon="ri-checkbox-circle-line" /><div><strong>{{ __('All clear') }}</strong><p>{{ __('No late payments, open questions or failed jobs.') }}</p></div></li>@endforelse</ol>
        </section>
        @if ($services)
            @php($most = max(1, ...array_map(fn ($d) => $d['sums'][Figures::currency()] ?? 0, $coming)))
            <section class="c-coming" data-c-block="next"><h2>{{ __('Two weeks ahead') }}</h2><p class="c-note">{{ __('Subscriptions that renew, day by day') }}</p>
                <ol>@foreach ($coming as $entry)<li @class(['is-none' => !$entry['names'], 'is-weekend' => $entry['day']->isWeekend(), 'is-today' => $loop->first]) style="--h: {{ round(($entry['sums'][Figures::currency()] ?? 0) / $most, 3) }}; --i: {{ $loop->index }}" title="{{ implode(', ', $entry['names']) }}"><time datetime="{{ $entry['day']->toDateString() }}"><span>{{ $entry['day']->translatedFormat('D') }}</span><b>{{ $entry['day']->translatedFormat('j') }}</b></time><i></i>@if ($entry['names'])<strong>{{ implode(' + ', Figures::lines($entry['sums'])) }}</strong><small>{{ count($entry['names']) === 1 ? $entry['names'][0] : trans_choice(':count people', count($entry['names'])) }}</small>@endif</li>@endforeach</ol></section>
        @endif
        @if ($activity->isNotEmpty())
            <section class="c-happened" data-c-block="activity"><h2>{{ __('Just happened') }}</h2>
                <ul class="c-feed">@foreach ($activity as $audit)<li><time>{{ $audit->created_at->diffForHumans(short: true) }}</time><span>{{ __(':who :did :what', ['who' => $audit->user?->name ?? __('The system'), 'did' => str_replace('_', ' ', $audit->event), 'what' => \Illuminate\Support\Str::of(class_basename($audit->auditable_type))->headline()->lower() . ' ' . $audit->auditable_id]) }}</span></li>@endforeach</ul></section>
        @endif
    </div>
    <p class="c-arrange" data-c-arrange data-queue="{{ __('Waits for you') }}" data-next="{{ __('Two weeks ahead') }}" data-activity="{{ __('Just happened') }}"><span>{{ __('Show here:') }}</span></p>
</div>
