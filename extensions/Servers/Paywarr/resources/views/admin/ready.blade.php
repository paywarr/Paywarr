@php use Paymenter\Extensions\Servers\Paywarr\Admin\Standing; @endphp
<ul style="display: grid; gap: 20px 24px; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr))" data-ready>
    @foreach ($steps as $step)
        <li data-state="{{ $step['state'] }}">
            <p style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px"><strong>{{ $step['name'] }}</strong><x-filament::badge :color="Standing::WORDS[$step['state']][2]">{{ __(Standing::WORDS[$step['state']][0]) }}</x-filament::badge></p>
            <p class="text-sm">{{ $step['says'] }}</p>
            @if ($step['url'] && $step['state'] !== 'good')<x-filament::link :href="$step['url']" :aria-label="__('Go there') . ': ' . $step['name']">{{ __('Go there') }}</x-filament::link>@endif
        </li>
    @endforeach
</ul>
