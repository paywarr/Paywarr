@vite(['themes/' . config('settings.theme') . '/css/appearance.css'], config('settings.theme'))
@if(is_file(base_path('themes/' . config('settings.theme') . '/js/script.js')))
@vite(['themes/' . config('settings.theme') . '/js/script.js'], config('settings.theme'))
@endif
