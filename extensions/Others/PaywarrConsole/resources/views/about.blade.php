<div class="c-page"><header class="c-head"><h1>{{ __('About Paywarr') }}</h1></header>
    <dl class="c-review">@foreach ($versions as $name => $version)<div><dt>{{ ucfirst($name) }}</dt><dd>{{ $version }}</dd></div>@endforeach</dl>
    <section class="c-block c-about"><h2>{{ __('Built on open source') }}</h2><p>{{ __('Paywarr runs on Paymenter, and uses Laravel, Livewire, Filament and Remix Icon. Their notices are kept with the software.') }}</p>
        @if ($licence)<h3>{{ __('Paymenter') }}</h3><pre tabindex="0">{{ $licence }}</pre>@endif
        <p class="c-note">{{ __('Fonts: SIL Open Font License 1.1.') }}</p></section></div>
