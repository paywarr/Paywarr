@php($account = collect((require base_path('themes/paywarr/data/navigation.php'))()['sections'])->firstWhere('key', 'account'))
<nav class="pw-subtabs" aria-label="{{ __('navigation.account') }}">
    @foreach($account['links'] as $group)
    @foreach($group['children'] ?? [] as $child)
    @continue(!($child['condition'] ?? true))
    <a href="{{ $child['url'] }}" wire:navigate @if($child['active'] ?? false) aria-current="page" @endif>{{ $child['name'] }}</a>
    @endforeach
    @endforeach
</nav>
