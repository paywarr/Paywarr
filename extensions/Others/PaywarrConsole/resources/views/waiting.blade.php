@php use Paymenter\Extensions\Others\PaywarrConsole\Queue; @endphp
<div class="c-page c-waiting">
    <header class="c-head"><div><h1>{{ __('Needs action') }}</h1><p>{{ __('Everything that waits for a person, most urgent first.') }}</p></div></header>
    <div class="c-chips" role="group" aria-label="{{ __('Show') }}"><button type="button" wire:click="$set('kind', 'all')" aria-pressed="{{ $kind === 'all' ? 'true' : 'false' }}">{{ __('Everything') }} <small>{{ $total }}</small></button>@foreach (Queue::KINDS as $key => $label)@if ($counts[$key] ?? 0)<button type="button" wire:click="$set('kind', '{{ $key }}')" aria-pressed="{{ $kind === $key ? 'true' : 'false' }}">{{ __($label) }} <small>{{ $counts[$key] }}</small></button>@endif @endforeach</div>
    @forelse (collect(Queue::WHEN)->intersectByKeys($groups) as $when => $label)
        <section class="c-tasks" data-when="{{ $when }}"><h2>{{ __($label) }} <b>{{ $groups[$when]->sum('n') }}</b></h2>
            <ol>@foreach ($groups[$when] as $item)@include('paywarr-console::parts.task', ['off' => true])@endforeach</ol></section>
    @empty
        <section class="c-tasks"><ol><li class="c-empty"><x-filament::icon icon="ri-checkbox-circle-line" /><div><strong>{{ __('Nothing waits') }}</strong><p>{{ __('New things show up here by themselves.') }}</p></div></li></ol></section>
    @endforelse
    @if ($later)<section class="c-tasks" data-when="put-off"><h2>{{ __('Put off or hidden by you') }} <b>{{ count($later) }}</b></h2><p>{{ __('Your colleagues still see these, and so does Health.') }}</p>
        <ol>@foreach ($later as $item)<li data-tone="calm" wire:key="off-{{ $item['key'] }}"><x-filament::icon :icon="$item['icon']" /><div><strong>{{ $item['title'] }}</strong><p>{{ $item['hidden'] ? __('Hidden until you take it back') : __('Comes back :when', ['when' => \Illuminate\Support\Carbon::createFromTimestamp($item['until'], config('app.timezone'))->translatedFormat('l H:i')]) }}</p></div><button type="button" class="c-button" wire:click="takeBack('{{ $item['key'] }}')">{{ __('Take back') }}<span class="c-sr"> {{ $item['title'] }}</span></button></li>@endforeach</ol></section>@endif
    @if ($unknown)<p class="c-note">{{ trans_choice('{1} Paywarr cannot say how one thing is doing, and it does not count as right.|[2,*] Paywarr cannot say how :count things are doing, and they do not count as right.', $unknown) }} <a href="{{ $health }}" wire:navigate>{{ __('See them in Health') }}</a></p>@endif
</div>
