@php($row = (require base_path('themes/paywarr/data/records.php'))['service']($service))
<div class="mc-page">
    <nav class="mc-crumbs" aria-label="{{ __('Breadcrumb') }}"><a href="{{ route('services') }}" wire:navigate>{{ __('services.services') }}</a> <span>{{ $service->product->name }}</span></nav>
    <header class="mc-record"><h1>{{ $service->product->name }}</h1><x-status :tone="$row['tone']">{{ $row['status'] }}</x-status><div>@include('parts.service.actions')</div></header>
    @include('parts.service.alert')
    <section class="mc-sheet"><h2>{{ __('services.product_details') }}</h2>@include('parts.service.facts')</section>
    @if(count($views) > 0)<section class="mc-sheet"><h2>{{ __('Your streaming access') }}</h2>@include('parts.service.extension')</section>@endif
</div>
