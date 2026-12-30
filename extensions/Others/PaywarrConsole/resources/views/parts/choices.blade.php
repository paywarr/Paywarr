@php($shown = $options())
@if ($shown !== [])
    <div class="c-choices" aria-label="{{ __('How customers see it') }}">
        <p>{{ __('How customers see it') }}</p>
        @foreach ($shown as $option)
            <section><h3>{{ $option['name'] !== '' ? $option['name'] : __('The question') }}</h3>@if ($option['about'] !== '')<p>{{ $option['about'] }}</p>@endif
                @if (in_array($option['type'], ['text', 'number'], true))<span class="c-blank" aria-hidden="true"></span>
                @elseif ($option['choices'] === [])<p>{{ __('No choices yet.') }}</p>
                @else<ul data-type="{{ $option['type'] }}">@foreach ($option['choices'] as $choice)<li><span>{{ $choice['name'] !== '' ? $choice['name'] : __('A choice') }}</span>@if ($choice['price'] !== '')<em>{{ $choice['price'] }}</em>@endif</li>@endforeach</ul>@endif
                @if ($option['missing'] !== [])<p class="c-warn"><x-filament::icon icon="ri-error-warning-line" />{{ __('Some choices have no price for: :periods. Customers get them for nothing there.', ['periods' => implode(', ', $option['missing'])]) }}</p>@endif</section>
        @endforeach
    </div>
@endif
