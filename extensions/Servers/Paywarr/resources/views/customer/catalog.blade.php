{{-- The selection for visitors: $groups as label => picture addresses; $shop: the shop's address. --}}
<div class="container mt-14" style="max-width:72rem"><h1 style="font-size:2rem;font-weight:800;margin-bottom:.3rem">{{ $title }}</h1>
    <p style="opacity:.75;margin-bottom:1.5rem">{{ $t('A taste of what\'s new and popular right now. Subscribers see it all, with search, on their own apps.') }}</p>
    @foreach (array_filter($groups) as $label => $posters)
        <h2 style="font-size:1.3rem;font-weight:700;margin:1.4rem 0 .8rem">{{ $label }}</h2><div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(6rem,1fr));gap:.7rem">
            @foreach ($posters as $src)
                <img src="{{ $src }}" alt="" loading="lazy" onerror="this.remove()" style="width:100%;aspect-ratio:2/3;object-fit:cover;border-radius:.7rem;background:rgba(127,127,127,.18)">
            @endforeach
        </div>
    @endforeach
    <div style="text-align:center;margin:2.5rem 0"><a href="{{ $shop }}" class="bg-primary text-white font-semibold rounded-lg px-5 py-3">{{ $t('See subscriptions') }}</a></div></div>
