@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
{{-- The picture and the words follow the service in focus among the cards below (script.js); the first one stands here without it. --}}
<section class="nv-hero nv-now-hero">
    <div class="nv-scene">
        @forelse($renewals as $row)
        <x-picture :src="$row['image']" :key="$row['product']" :lazy="!$loop->first" data-nv-lay="{{ $loop->index }}" :hidden="!$loop->first" />
        @empty
        <x-picture :src="(require base_path('themes/paywarr/data/picture.php'))('art_front')" key="snow" :lazy="false" />
        @endforelse
        <i class="nv-beam"></i>
    </div>
    <div class="nv-wrap">
        <h1 data-pw-headline>{{ $greeting }}, {{ $first }}</h1>
        @if($nextDue)
        <p class="nv-lead"><span class="nv-st" data-tone="warning">{{ __($o . 'due_one', ['invoice' => $nextDue['title'], 'amount' => $nextDue['total'], 'when' => $nextDue['due'] ?? '']) }}</span></p>
        <div class="nv-acts"><a class="nv-btn is-main" href="{{ $nextDue['url'] }}" wire:navigate>{{ __($o . 'pay_now') }}</a></div>
        @else
        <p class="nv-lead">{{ __($o . ($renewals ? 'all_settled' : 'no_services')) }}</p>
        @unless($renewals)<div class="nv-acts"><a class="nv-btn is-main" href="{{ route('home') }}#subscriptions">{{ __($o . 'explore') }}</a></div>@endunless
        @endif
        @foreach($renewals as $row)
        <div class="nv-now" data-nv-now="{{ $loop->index }}" @unless($loop->first) hidden @endunless>
            <p class="nv-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</p>
            <h2>{{ $row['title'] }}</h2>
            <p>{{ $row['price'] }} {{ $row['period'] }}@if($row['renews']). {{ __('services.renews_on') }} {{ $row['renews'] }}@endif</p>
            <div class="nv-acts"><a class="nv-btn {{ $nextDue ? '' : 'is-main' }}" href="{{ $row['url'] }}" wire:navigate>{{ __('Manage') }}<span class="sr-only"> {{ $row['title'] }}</span></a></div>
        </div>
        @endforeach
    </div>
</section>
