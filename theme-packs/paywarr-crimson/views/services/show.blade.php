@php($row = (require base_path('themes/paywarr/data/records.php'))['service']($service))
@php($row['media'] = collect((require base_path('themes/paywarr/data/media.php'))()['services'])->firstWhere('id', $service->id))
@php(require base_path('themes/paywarr/data/texts.php'))
<div class="cr-wrap cr-page">
    <x-back :href="route('services')">{{ __('services.services') }}</x-back>
    <x-unit :$row tag="h1" :manage="false" class="cr-thread" />
    @include('parts.service.alert')
    <div class="cr-svc-one">
        @if(count($views) > 0)
        <section class="cr-pane cr-pad cr-ext">@include('parts.service.extension')</section>
        @endif
        <section class="cr-pane cr-pad cr-side" aria-labelledby="cr-facts">
            <h2 class="cr-h" id="cr-facts">{{ __('services.product_details') }}</h2>
            @include('parts.service.facts')
            @if($service->cancellable || $service->upgradable || count($buttons) > 0)
            @include('parts.service.actions')
            @endif
        </section>
    </div>
</div>
