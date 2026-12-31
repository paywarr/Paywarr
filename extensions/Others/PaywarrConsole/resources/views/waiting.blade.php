@php use Paymenter\Extensions\Others\PaywarrConsole\Queue; @endphp
<div class="c-page c-waiting">
    <header class="c-head"><div><h1>{{ __('Needs action') }}</h1><p>{{ __('Everything that waits for a person, most urgent first.') }}</p></div></header>
    <div class="c-chips" role="group" aria-label="{{ __('Show') }}"><button type="button" wire:click="$set('kind', 'all')" aria-pressed="{{ $kind === 'all' ? 'true' : 'false' }}">{{ __('Everything') }} <small>{{ $total }}</small></button>@foreach (Queue::KINDS as $key => $label)@if ($counts[$key] ?? 0)<button type="button" wire:click="$set('kind', '{{ $key }}')" aria-pressed="{{ $kind === $key ? 'true' : 'false' }}">{{ __($label) }} <small>{{ $counts[$key] }}</small></button>@endif @endforeach</div>
    @forelse (collect(Queue::WHEN)->intersectByKeys($groups) as $when => $label)
        <section class="c-tasks" data-when="{{ $when }}"><h2>{{ __($label) }} <b>{{ $groups[$when]->sum('n') }}</b></h2>
            <ol>@foreach ($groups[$when] as $item)@include('paywarr-console::parts.task')@endforeach</ol></section>
    @empty
        <section class="c-tasks"><ol><li class="c-empty"><x-filament::icon icon="ri-checkbox-circle-line" /><div><strong>{{ __('Nothing waits') }}</strong><p>{{ __('New things show up here by themselves.') }}</p></div></li></ol></section>
    @endforelse
    @if ($unknown)<p class="c-note">{{ trans_choice('{1} Paywarr cannot say how one thing is doing, and it does not count as right.|[2,*] Paywarr cannot say how :count things are doing, and they do not count as right.', $unknown) }} <a href="{{ $health }}" wire:navigate>{{ __('See them in Health') }}</a></p>@endif
</div>
