@php([$word, $tone] = \Paymenter\Extensions\Others\PaywarrConsole\Person::standing($person))
@php($h = $full ? 'h1' : 'h2')
<div class="c-person">@include('paywarr-console::parts.face', ['user' => $person])<div><{{ $h }}>{{ $person->name ?: __('No name') }}</{{ $h }}><p>{{ $person->email }}</p></div><b class="c-word" data-tone="{{ $tone }}">{{ $word }}</b></div>
@if ($full)<p class="c-since">{{ __('Customer since :date', ['date' => $person->created_at?->translatedFormat('j F Y')]) }}</p>@endif
<p class="c-links">@if (!$full)<a class="c-button is-main" href="{{ \Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Customer::getUrl(['person' => $person->id]) }}" wire:navigate>{{ __('Open customer') }}</a>@endif @foreach ($links as [$label, $icon, $url])<a class="c-button" href="{{ $url }}" wire:navigate><x-filament::icon :icon="$icon" />{{ $label }}</a>@endforeach</p>
