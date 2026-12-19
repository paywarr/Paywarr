@props(['name', 'number' => null, 'since' => null, 'active' => null])
{{-- The card a member carries: only decoration around facts that are also on the page. --}}
<div {{ $attributes->merge(['class' => 'pp-card']) }}>
    <x-engraving />
    <span class="pp-card-house">{{ config('app.name') }}</span>
    <span class="pp-card-seal" aria-hidden="true"></span>
    <strong class="pp-card-name">{{ $name }}</strong>
    <span class="pp-card-row">
        @if($number)<span>No. {{ str_pad($number, 5, '0', STR_PAD_LEFT) }}</span>@endif
        @if($since)<span>{{ __('Member since :date', ['date' => $since]) }}</span>@endif
    </span>
</div>
