{{-- Movie nights: $parties with id, title, at, text, coming, going, link, thread; $links to the customer's servers. --}}
@extendsFirst(['customer.frame', 'wizarr::customer.frame'])
@section('customer')
@if (!$parties)
    {{ \Paymenter\Extensions\Servers\Paywarr\CustomerPage::blank($t('No movie night is planned right now. We tell you when there is one.')) }}
@endif
@foreach ($parties as $party)
    <div class="bg-background-secondary" style="border-radius:1rem;padding:1.2rem 1.4rem;margin-bottom:1rem">
        <div style="font-size:1.3rem;font-weight:800">{{ $party['title'] }}</div>
        <div style="opacity:.8;margin:.2rem 0 .6rem">{{ date($t('M j, H:i'), $party['at']) }} · <span data-at="{{ $party['at'] }}" style="font-variant-numeric:tabular-nums"></span> · {{ $party['coming'] === 1 ? $t('1 is coming') : $t(':count are coming', ['count' => $party['coming']]) }}</div>
        @if ($party['text'] !== '')
            <p style="white-space:pre-line;margin-bottom:.8rem">{{ $party['text'] }}</p>
        @endif
        <div style="display:flex;gap:.6rem;flex-wrap:wrap;align-items:center">
            <form method="post" style="display:inline">@csrf<input type="hidden" name="party" value="{{ $party['id'] }}"><input type="hidden" name="going" value="{{ $party['going'] ? '0' : '1' }}">
                <button type="submit" class="{{ $party['going'] ? 'border border-neutral' : 'bg-primary text-white' }} font-semibold rounded-lg px-4 py-2">{{ $party['going'] ? $t('✓ You\'re coming (cancel)') : $t('I\'m coming') }}</button></form>
            @if ($party['link'] !== '')
                <a class="border border-neutral rounded-lg px-4 py-2" target="_blank" href="{{ $party['link'] }}">{{ $t('Open :title', ['title' => $party['title']]) }}</a>
            @endif
            @foreach ($links as $link)
                <a class="border border-neutral rounded-lg px-4 py-2" target="_blank" href="{{ $link['url'] }}">{{ $link['label'] }}</a>
            @endforeach
            @if ($party['thread'] !== '')
                <a class="border border-neutral rounded-lg px-4 py-2" target="_blank" href="{{ $party['thread'] }}">{{ $t('Talk along on Discord') }}</a>
            @endif
        </div>
    </div>
@endforeach
<script>(function(){var f={!! json_encode($t('in :d d :h h :m min')) !!},now={!! json_encode($t('Now!')) !!};function tick(){document.querySelectorAll("[data-at]").forEach(function(c){var s=(+c.dataset.at*1000-Date.now())/1000|0;c.textContent=s<=0?now:f.replace(":d",s/86400|0).replace(":h",(s%86400)/3600|0).replace(":m",(s%3600)/60|0);});}tick();setInterval(tick,30000);})();</script>
@endsection
