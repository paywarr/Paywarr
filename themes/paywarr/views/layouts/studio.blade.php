{{-- What Theme Studio's page document adds to the head: the values the owner chose, and movement only when a part has it. --}}
@php($studio = (require base_path('themes/paywarr/data/studio.php'))())
@if($studio)
@php($studioTheme = (static fn (string $file) => is_file($file) ? require $file : [])(base_path('themes/' . basename($studio['design']) . '/theme.php')))
<style data-paywarr-studio>
{!! Paywarr\Studio\Look::css($studio['document'], $studioTheme) !!}
@if(auth()->check() && Paywarr\Studio\Menu::chosen($studio['document']))
{!! file_get_contents(base_path('themes/paywarr/data/studio/menu.css')) !!}
{!! Paywarr\Studio\Menu::css($studio['document'], $studioTheme) !!}
@endif
</style>
@if($effects = Paywarr\Studio\Layout::moving($studio['document']))
<style>{!! implode("\n", $effects) !!}</style>
<script type="module" src="{{ asset('paywarr/studio/effects.js') }}?v={{ substr(md5_file(public_path('paywarr/studio/effects.js')) ?: '', 0, 8) }}"></script>
@endif
@endif
