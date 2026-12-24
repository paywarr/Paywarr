@php($row = (require base_path('themes/paywarr/data/records.php'))['service']($service))
@php(require base_path('themes/paywarr/data/texts.php'))
<div class="nv-page">
    <a class="nv-back" href="{{ route('services') }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ __('services.services') }}</a>
    <header class="nv-head"><div><h1>{{ $row['title'] }}</h1><p>{{ $row['price'] }} {{ $row['period'] }}</p></div><p class="nv-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</p></header>
    @if($row['renews'] && $row['progress'] !== null)
    <section class="nv-reach" aria-label="{{ __('services.renews_on') }} {{ $row['renews'] }}">
        <p><small>{{ __('services.renews_on') }}</small><b>{{ $row['renews'] }}</b></p>
        <p><small>{{ Str::ucfirst(trans_choice('paywarr-theme::overview.days', $row['days'])) }}</small><b>{{ $row['days'] }}</b></p>
        <x-period :row="$row" />
    </section>
    @endif
    @include('parts.service.alert')
    <div @class(['nv-cols' => count($views) > 0])>
        @if(count($views) > 0)<section class="nv-pane nv-access">@include('parts.service.extension')</section>@endif
        <aside class="nv-pane nv-facts" aria-labelledby="nv-facts">
            <header><h2 id="nv-facts">{{ __('services.product_details') }}</h2></header>
            @include('parts.service.facts')
            @if($service->cancellable || $service->upgradable || count($buttons) > 0)@include('parts.service.actions')@endif
        </aside>
    </div>
</div>
