@php
    use Paymenter\Extensions\Others\PaywarrSeasons\Calendar;
    use Paymenter\Extensions\Others\PaywarrSeasons\PaperTown;
    use Paymenter\Extensions\Others\PaywarrSeasons\PaywarrSeasons;
    $t = fn (string $text, array $with = []) => PaywarrSeasons::t($text, $with);
    $file = fn (string $name) => route('seasons.town.file', ['version' => PaperTown::version(), 'file' => $name], false);
    $gift = PaperTown::ART;
    $ready = array_keys($doors, 'ready');
    $first = in_array($today, $ready, true) ? $today : ($ready[0] ?? null);
    $shop = config('app.name', 'Paymenter');
    $trees = [[3, 1.1, 14, .8, 31, 1, 47, .7, 66, 1.15, 83, .9, 96, 1.2], [1, .9, 17, 1.1, 35, .75, 52, 1, 69, .8, 88, 1.1], [5, 1, 19, .7, 33, 1.1, 50, .8, 67, 1, 81, .7, 97, 1], [2, 1.2, 12, .8, 30, 1, 50, .7, 72, 1.1, 90, .85, 98, 1.1], [8, .8, 20, 1.1, 29, .7, 39, 1, 61, 1.05, 70, .75, 80, 1.1, 93, .8]];
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-motion="{{ $mood }}" data-light="{{ $light }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><meta name="theme-color" content="#0f1a36">
    <title>{{ $t('Christmas calendar') }} · {{ $shop }}</title>
    <link rel="preload" href="{{ $file('grenze-gotisch.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ $file('town.css') }}">
    <script>(function (d) { try { d.motion = localStorage.getItem('paywarr-town-motion') || d.motion; } catch (e) {} if (matchMedia('(prefers-reduced-motion: reduce)').matches) d.still = ''; })(document.documentElement.dataset);</script>
    <script src="{{ $file('town.js') }}" defer></script>
</head>
<body style="--p:{{ round($lit / 24, 3) }}" data-today="{{ $today }}" data-snow="{{ $snow }}" @if ($preview !== null) data-preview="{{ json_encode($preview) }}" @endif data-token="{{ csrf_token() }}">
<svg width="0" height="0" class="defs" aria-hidden="true"><defs>
    @foreach ($cuts as $name => $path)<symbol id="cut-{{ $name }}" viewBox="0 0 40 40"><path fill-rule="evenodd" d="{{ $path }}"/></symbol>@endforeach
    <symbol id="fir" viewBox="0 0 80 130"><path fill-rule="evenodd" d="M40 0 58 34H50L68 68H57L78 108H45v22H35v-22H2L23 68H12L30 34H22ZM40 20l-5 9 5 9 5-9ZM32 54l-5 9 5 9 5-9Zm16 0-5 9 5 9 5-9ZM26 86l-6 9 6 9 6-9Zm28 0-6 9 6 9 6-9ZM40 80l-5 8 5 8 5-8Z"/></symbol>
    <radialGradient id="inside" cx=".5" cy=".85" r="1"><stop offset="0" stop-color="var(--glow-1)"/><stop offset=".55" stop-color="var(--glow-2)"/><stop offset="1" stop-color="var(--glow-3)"/></radialGradient>
</defs></svg>

<a class="skip" href="#door-{{ $first ?? 1 }}">{{ $t('Skip to the doors') }}</a>
@if ($preview !== null)<p class="ribbon" role="note">{{ $t('Preview. Nothing here is given to anyone.') }}</p>@endif
<header class="bar">
    <a class="back" href="{{ route('dashboard') }}"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M12 4 6 10l6 6"/></svg>{{ $shop }}</a>
    <details class="mood"><summary>{{ $t('Motion and sound') }}</summary><div>
        <fieldset><legend>{{ $t('Motion') }}</legend>@foreach (['full' => 'Full', 'calm' => 'Calm', 'off' => 'Off'] as $key => $name)<label><input type="radio" name="motion" value="{{ $key }}"><span>{{ $t($name) }}</span></label>@endforeach</fieldset>
        <label class="sound"><input type="checkbox" id="sound" role="switch"><span>{{ $t('Sound') }}</span></label>
        <p class="still-note">{{ $t('Your device asks for less motion, so nothing moves.') }}</p>
    </div></details>
</header>

<main>
<section class="scene" aria-labelledby="title">
    <div class="sky" aria-hidden="true"><div class="moon"></div>
        <svg class="ridge r1" viewBox="0 0 1600 400" preserveAspectRatio="none"><path d="M0 400V210L120 130 210 190 330 70 450 180 560 110 690 220 800 60 930 200 1040 120 1160 210 1290 80 1400 180 1500 120 1600 190V400Z"/></svg>
        <svg class="ridge r2" viewBox="0 0 1600 400" preserveAspectRatio="none"><path d="M0 400V250Q100 180 220 230T450 190 660 250 880 180 1100 250 1330 190 1600 240V400Z"/></svg></div>
    <div class="intro" data-live="intro">
        <h1 id="title">{{ $t('Christmas calendar') }} <span>{{ $year }}</span></h1>
        <p>@if ($today === 0){{ $t('The first house lights up on December 1.') }}@elseif ($lit === 24){{ $t('Every house is lit. Merry Christmas!') }}@else{{ $t('One house a night, until the light reaches the star.') }} {{ $lit > 0 ? $t(':n of 24 are lit.', ['n' => $lit]) : '' }}@endif</p>
        @if (!$may)<p class="note">{{ $t('The doors open for customers with an active subscription.') }}</p>@endif
        @if ($notice !== '')<p class="note" role="status">{{ $notice }}</p>@endif
        @if ($error !== '')<p class="note is-bad" role="alert">{{ $error }}</p>@endif
        <div class="now">
            @if ($first !== null)<a class="go" href="#door-{{ $first }}" data-open="{{ $first }}">{{ $t('Open door :day', ['day' => $first]) }}</a>@endif
            @if ($left !== null)<p class="next">{{ $t('Next door in') }} <time data-left="{{ $left }}">{{ sprintf('%02d:%02d:%02d', intdiv($left, 3600), intdiv($left % 3600, 60), $left % 60) }}</time></p>@endif
        </div>
    </div>
    <ol class="town" data-live="town" reversed>
        @foreach ($terraces as $i => [$from, $to])
        <li class="terrace t{{ 5 - $i }}"><ol>
            @foreach (range($from, $to) as $day)
            @php $h = PaperTown::house($day); $state = $doors[$day]; @endphp
            <li class="house is-{{ $state }} @if ($day === $today) is-today @endif @if ($h['tower']) is-tower @endif" id="door-{{ $day }}" style="--n:{{ $day }}">
                <span class="bloom" aria-hidden="true"></span>
                <svg viewBox="0 {{ $h['tower'] ? -46 : 0 }} 200 {{ $h['tower'] ? 326 : 280 }}" aria-hidden="true" focusable="false">
                    @if ($h['chimney'] !== null)<path class="wall" d="M{{ $h['chimney'] }} {{ $h['eaves'] + 6 }}V{{ $h['top'] + 2 }}h15v{{ $h['eaves'] - $h['top'] + 4 }}Z"/><path class="snow" d="M{{ $h['chimney'] - 1 }} {{ $h['top'] + 2 }}h17"/>@endif
                    <path class="wall" d="{{ $h['wall'] }}"/><path class="windows" d="{{ $h['windows'] }}"/><path class="snow" d="{{ $h['roof'] }}"/>
                    @if ($h['tower'])<use class="star" href="#cut-star" x="72" y="-44" width="56" height="56"/>@endif
                    <path class="inside" d="M64 262V184a36 36 0 0 1 72 0v78Z"/>
                    <use class="found" href="{{ isset($cards[$day]) ? '#cut-' . ($gift[$cards[$day]['type']] ?? 'gift') : '' }}" x="78" y="190" width="44" height="44"/>
                    <g class="flap"><path d="M64 262V184a36 36 0 0 1 72 0v78Z"/><use href="#cut-{{ $h['cut'] }}" x="84" y="158" width="32" height="32"/><text x="100" y="248">{{ $day }}</text></g>
                    <path class="ajar" d="M64 262V184c0-14-6-28-22-34v124Z"/>
                    <path class="drift" d="M-6 270q30-16 62-12 20 3 44 0t46 1q32-3 60 11-40 9-106 9T-6 270Z"/>
                </svg>
                @if ($state === 'ready')
                    <form method="post" action="{{ $preview === null ? route('seasons.calendar.open', ['day' => $day]) : '' }}">@csrf<button type="submit" data-day="{{ $day }}">{{ $t('Open door :day', ['day' => $day]) }}@if ($day === $today)<span class="tag" aria-hidden="true">{{ $t('Today') }}</span>@endif</button></form>
                @elseif ($state === 'open')
                    <button type="button" data-see="{{ $day }}" data-card="{{ json_encode($cards[$day]) }}">{{ $t('Door :day: :gift. See it again', ['day' => $day, 'gift' => $cards[$day]['name']]) }}</button>
                @else
                    <p>{{ $state === 'missed' ? $t('Door :day was missed', ['day' => $day]) : $t('Door :day opens on December :day', ['day' => $day]) }}</p>
                @endif
            </li>
            @endforeach
        </ol>
            <svg class="hill" viewBox="0 0 1600 200" preserveAspectRatio="none" aria-hidden="true"><path class="earth" d="M0 200V{{ 58 + $i * 6 }}Q200 {{ $i % 2 ? 8 : 34 }} 420 44T840 {{ $i % 2 ? 26 : 50 }} 1230 40 1600 {{ $i % 2 ? 60 : 30 }}V200Z"/><path class="crest" d="M0 {{ 58 + $i * 6 }}Q200 {{ $i % 2 ? 8 : 34 }} 420 44T840 {{ $i % 2 ? 26 : 50 }} 1230 40 1600 {{ $i % 2 ? 60 : 30 }}"/></svg>
            <div class="woods" aria-hidden="true">@foreach (array_chunk($trees[4 - $i], 2) as [$x, $size])<svg style="left:{{ $x }}%;--s:{{ $size }}"><use href="#fir"/></svg>@endforeach</div>
        </li>
        @endforeach
    </ol>
</section>

<section class="shelf" data-live="shelf" aria-labelledby="found">
    <div class="found-head"><h2 id="found">{{ $t('What you found') }}</h2>@if ($discount !== null)<p class="wait">{{ $discount }} {{ $t('No code needed.') }}</p>@endif</div>
    @if ($cards === [])<p class="empty">{{ $t('Open a door, and what you get shows here.') }}</p>@else
    <ul class="cards">@foreach ($cards as $card)
        <li class="card" data-rarity="{{ $card['rarity'] }}"><svg aria-hidden="true"><use href="#cut-{{ $gift[$card['type']] ?? 'gift' }}"/></svg>
            <div><h3>{{ $card['name'] }}</h3><p class="meta">{{ $t('Door :day', ['day' => $card['day']]) }}, {{ $card['rarityName'] }}@if ($card['value'] !== ''). {{ $card['value'] }}@endif</p>
                @if ($card['got'] !== '' && ($loop->index < 2 || $card['code'] !== ''))<p>{{ $card['got'] }}</p>@elseif ($loop->index < 2 && $card['text'] !== '')<p>{{ $card['text'] }}</p>@endif
                @if ($card['code'] !== '')<p class="code"><code>{{ $card['code'] }}</code><button type="button" data-copy="{{ $card['code'] }}" data-done="{{ $t('Copied') }}">{{ $t('Copy code') }}</button></p>@endif
                @if ($card['image'] !== '')<img src="{{ $card['image'] }}" alt="" loading="lazy">@endif
                @if ($card['link'] !== '')<p><a href="{{ $card['link'] }}" target="_blank" rel="noopener noreferrer">{{ $card['linkText'] }}</a></p>@endif</div></li>
    @endforeach</ul>@endif
    <div class="odds"><h2>{{ $t('The odds') }}</h2><p>{{ $t('How the 24 doors are shared out by rarity. The gifts are set before December, the same for everyone; a surprise door draws when you open it.') }}@if ($rules['eve_rare']) {{ $t('Door 24 draws only Rare or better.') }}@endif</p>
        <dl>@foreach (Calendar::RARITIES as $key => $name)<div data-rarity="{{ $key }}" style="--v:{{ $odds[$key] }}"><dt>{{ $t($name) }}</dt><dd>{{ (float) $odds[$key] }}%</dd></div>@endforeach</dl></div>
</section>
</main>

<dialog class="stage" aria-labelledby="gift-name" data-waiting="{{ $t('Someone is coming to the door') }}" data-lost="{{ $t('The connection was lost. Your door is safe: the page shows whether it opened.') }}" data-next="{{ $t('Open door :day') }}">
    <canvas aria-hidden="true"></canvas>
    <div class="set" aria-hidden="true">
        <div class="light"></div>
        <div class="box"><div class="wash"></div>
            <svg class="pop p1" viewBox="0 0 400 480"><circle cx="200" cy="215" r="150"/><path d="M0 480V330q70-60 140-20t130-30 130 40v160Z"/></svg>
            <div class="pop hero"><svg class="icon"><use href=""/></svg><svg class="icon two"><use href=""/></svg><b></b></div>
            <svg class="pop p2" viewBox="0 0 400 480"><g class="firs"><use href="#fir" x="-14" y="270" width="110" height="190"/><use href="#fir" x="310" y="250" width="118" height="210"/></g><g class="eve">@foreach ([[2, -22, 286, .62], [10, 62, 326, .5], [21, 246, 322, .52], [8, 316, 282, .64]] as [$d, $x, $y, $size])@php $h = PaperTown::house($d); @endphp<g transform="translate({{ $x }} {{ $y }}) scale({{ $size }})"><path d="{{ $h['wall'] }}"/><path class="lit" d="{{ $h['windows'] }}M64 262V184a36 36 0 0 1 72 0v78Z"/><path class="top" d="{{ $h['roof'] }}"/></g>@endforeach</g><path d="M0 484v-74q90-34 190-8t210-14v96Z"/><path class="rim" d="M-4 410q94-34 194-8t214-14"/></svg></div>
        <div class="leaf left"><svg viewBox="0 0 200 480"><path fill-rule="evenodd" d="M200 0A200 200 0 0 0 0 200V480H200ZM140 94L155 118L140 142L125 118ZM88 131L100 150L88 169L76 150ZM140 172L155 196L140 220L125 196ZM50 201L63 222L50 243L37 222ZM100 222L118 250L100 278L82 250ZM154 271L166 290L154 309L142 290ZM50 289L63 310L50 331L37 310ZM100 322L118 350L100 378L82 350ZM154 373L166 392L154 411L142 392ZM50 379L63 400L50 421L37 400ZM100 426L110 440L100 454L90 440Z"/></svg></div>
        <div class="leaf right"><svg viewBox="0 0 200 480"><path fill-rule="evenodd" d="M0 0A200 200 0 0 1 200 200V480H0ZM60 94L75 118L60 142L45 118ZM112 131L124 150L112 169L100 150ZM60 172L75 196L60 220L45 196ZM150 201L163 222L150 243L137 222ZM100 222L118 250L100 278L82 250ZM46 271L58 290L46 309L34 290ZM150 289L163 310L150 331L137 310ZM100 322L118 350L100 378L82 350ZM46 373L58 392L46 411L34 392ZM150 379L163 400L150 421L137 400ZM100 426L110 440L100 454L90 440Z"/></svg></div>
        <div class="seal"><svg><use href=""/></svg><b></b></div>
    </div>
    <div class="told" aria-live="polite"><p class="rarity"></p><h2 id="gift-name" tabindex="-1"></h2><p class="value"></p><p class="text"></p><p class="got"></p>
        <p class="code" hidden><code></code><button type="button" data-copy="" data-done="{{ $t('Copied') }}">{{ $t('Copy code') }}</button></p>
        <p class="more" hidden><a target="_blank" rel="noopener noreferrer"></a></p></div>
    <div class="do"><button type="button" class="next-door" hidden></button><button type="button" class="done">{{ $t('Back to the town') }}</button><button type="button" class="pass">{{ $t('Skip') }}</button></div>
</dialog>
</body>
</html>
