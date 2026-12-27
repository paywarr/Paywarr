{{-- The kind of menu the owner chose in Theme Studio, for members, where the design's own steps aside. Included by layouts/app, and with $bar by each design's top bar. --}}
@auth
@unless(app()->bound('wizarr.guestLocked') && app('wizarr.guestLocked'))
@php($studio = (require base_path('themes/paywarr/data/studio.php'))())
@if($studio && Paywarr\Studio\Menu::chosen($studio['document']))
{!! Paywarr\Studio\Menu::html($studio['document'], Paywarr\Studio\Menu::apply($studio['document']['navigation'], (require base_path('themes/paywarr/data/places.php'))(false), $studio['audience']), $bar ?? false, fn (string $name): string => svg($name)->toHtml()) !!}
@endif
@endunless
@endauth
