{{-- What comes in the next 30 days: $days as label => items with title, sub and poster; $shop: the shop's address, for visitors only. --}}
<div class="container mt-14" style="max-width:72rem"><h1 style="font-size:2rem;font-weight:800;margin-bottom:.3rem">{{ $title }}</h1>
    <p style="opacity:.75;margin-bottom:1.5rem">{{ $t('New episodes and movies on their way to the server in the next 30 days. Dates can move a little.') }}</p>
    @if (!$days)
        <p style="opacity:.8">{{ $t('Nothing planned right now. Have a look again soon.') }}</p>
    @endif
    @foreach ($days as $label => $items)
        <h2 style="font-size:1.15rem;font-weight:700;margin:1.6rem 0 .7rem">{{ $label }}</h2><div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(8.5rem,1fr));gap:.9rem">
            @foreach ($items as $item)
                <div>
                    @if ($item['poster'] !== '')
                        <img src="{{ $item['poster'] }}" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.style.visibility='hidden'" style="width:100%;aspect-ratio:2/3;object-fit:cover;border-radius:.8rem;background:rgba(127,127,127,.18)">
                    @else
                        <div style="width:100%;aspect-ratio:2/3;border-radius:.8rem;background:rgba(127,127,127,.18)"></div>
                    @endif
                    <div style="font-weight:600;margin-top:.4rem;line-height:1.25">{{ $item['title'] }}</div><div style="opacity:.7;font-size:.85rem">{{ $item['sub'] }}</div></div>
            @endforeach
        </div>
    @endforeach
    @if ($shop !== null)
        <div style="text-align:center;margin:2.5rem 0"><a href="{{ $shop }}" class="bg-primary text-white font-semibold rounded-lg px-5 py-3">{{ $t('See subscriptions') }}</a></div>
    @endif
</div>
