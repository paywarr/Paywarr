{{-- Before a ticket is written: what is already known, and the quicker ways to an answer. Nothing without Paywarr. --}}
@php($pwFirst = app()->bound('paywarr.support') ? app('paywarr.support') : [])
@if($pwFirst)
<aside class="pw-first" aria-label="{{ __('Before you write') }}">
    @forelse($pwFirst['known'] as $one)
    <p class="is-known"><b>{{ $one['title'] }}</b> {{ $one['text'] }}</p>
    @empty
    <p>{{ __('No faults are reported right now.') }}</p>
    @endforelse
    <p class="pw-first-ways">@foreach($pwFirst['ways'] as $way)<a href="{{ $way['url'] }}">{{ $way['name'] }}</a>@endforeach</p>
</aside>
@endif
