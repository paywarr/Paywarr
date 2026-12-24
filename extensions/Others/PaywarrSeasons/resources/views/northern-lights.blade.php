@php
    use Paymenter\Extensions\Others\PaywarrSeasons\Calendar;
    use Paymenter\Extensions\Others\PaywarrSeasons\NorthernLights;
    use Paymenter\Extensions\Others\PaywarrSeasons\PaywarrSeasons;
    $t = fn (string $text, array $with = []) => PaywarrSeasons::t($text, $with);
    $file = fn (string $name) => route('seasons.lights.file', ['version' => NorthernLights::version(), 'file' => $name], false);
    $gift = fn (string $type) => $file('gift-' . (NorthernLights::ART[$type] ?? 'gift') . '.webp');
    $ready = array_keys($doors, 'ready');
    $first = in_array($today, $ready, true) ? $today : ($ready[0] ?? null);
    $missed = count(array_keys($doors, 'missed'));
    $shop = config('app.name', 'Paymenter');
    $clock = fn (int $s) => sprintf('%02d:%02d:%02d', intdiv($s, 3600), intdiv($s % 3600, 60), $s % 60);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-motion="{{ $mood }}" data-light="{{ $light }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><meta name="theme-color" content="#070b1a">
    <title>{{ $t('Christmas calendar') }} · {{ $shop }}</title>
    <link rel="preload" href="{{ $file('gilda-display.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ $file('lights.css') }}">
    <script>(function (d) { try { d.motion = localStorage.getItem('paywarr-calendar-motion') || d.motion; } catch (e) {} if (matchMedia('(prefers-reduced-motion: reduce)').matches) d.still = ''; })(document.documentElement.dataset);</script>
    <script src="{{ $file('lights.js') }}" defer></script>
</head>
<body data-today="{{ $today }}" data-lit="{{ $lit }}" data-snow="{{ $snow }}" data-files="{{ dirname($file('lights.js')) }}/" @if ($preview !== null) data-preview="{{ json_encode($preview) }}" @endif data-token="{{ csrf_token() }}">
<canvas class="sky" aria-hidden="true"></canvas>
<a class="skip" href="#door-{{ $first ?? 1 }}">{{ $t('Skip to the doors') }}</a>
<div class="page">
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
<section class="hero" data-live="hero" aria-labelledby="title">
    <div class="say"><h1 id="title">{{ $t('Christmas calendar') }} {{ $year }}</h1>
        <p>@if ($today === 0){{ $t('The first door opens on December 1.') }}@elseif ($lit === 24){{ $t('Every door is open. Merry Christmas!') }}@elseif ($rules['catch_up']){{ $t('Twenty-four doors, a new one every day at midnight. A door you miss waits until December 31.') }}@else{{ $t('Twenty-four doors, a new one every day at midnight. Each closes when its day is over.') }}@endif</p>
        @if (!$may)<p class="note">{{ $t('The doors open for customers with an active subscription.') }}</p>@endif
        @if ($notice !== '')<p class="note" role="status">{{ $notice }}</p>@endif
        @if ($error !== '')<p class="note is-bad" role="alert">{{ $error }}</p>@endif</div>
    <dl class="stats"><div><dt>{{ $t('Opened') }}</dt><dd>{{ $lit }}<small>/24</small></dd></div>@if ($missed || !$rules['catch_up'])<div><dt>{{ $t('Missed') }}</dt><dd>{{ $missed }}</dd></div>@endif @if ($today)<div><dt>{{ $t('Today') }}</dt><dd>{{ $t('Dec :day', ['day' => $today]) }}</dd></div>@endif</dl>
    <div class="track" role="img" aria-label="{{ $t(':n of 24 doors opened', ['n' => $lit]) }}">@foreach ($doors as $day => $state)<i class="is-{{ $state }} @if ($day === $today) is-today @endif" @isset($cards[$day]) data-rarity="{{ $cards[$day]['rarity'] }}" @endisset></i>@endforeach<b></b></div>
</section>

<section class="calendar" aria-labelledby="doors">
    <div class="head"><h2 id="doors">{{ $t('The doors') }}</h2><ul class="legend">@foreach (['ready' => 'Ready', 'open' => 'Opened', 'missed' => 'Missed', 'locked' => 'Locked'] as $key => $name)@if ($key !== 'missed' || $missed)<li class="is-{{ $key }}">{{ $t($name) }}</li>@endif @endforeach</ul></div>
    <ol class="doors" data-live="doors">
        @foreach ($doors as $day => $state)
        @php $card = $cards[$day] ?? null; $size = $day === 24 ? '' : 's-'; @endphp
        <li class="door is-{{ $state }} @if ($day === $today) is-today @endif @if ($day === 24) is-eve @endif" id="door-{{ $day }}" @if ($card) data-rarity="{{ $card['rarity'] }}" @endif style="--leaf:url('{{ $file($size . 'leaf-' . $day . '.webp') }}')">
            <div class="art" aria-hidden="true"><i class="halo"></i><img src="{{ $file($size . 'frame-' . $day . '.webp') }}" alt="" width="360" height="450" loading="{{ $day > 13 ? 'lazy' : 'eager' }}"><i class="in"></i>
                <img class="found" @if ($card) src="{{ $gift($card['type']) }}" @endif alt="" width="160" height="160">
                <span class="leaf"><img src="{{ $file($size . 'leaf-' . $day . '.webp') }}" alt="" width="360" height="450" loading="{{ $day > 13 ? 'lazy' : 'eager' }}"><i class="shine"></i></span>@if ($day === 24)<span class="leaf half"><img src="{{ $file('leaf-24.webp') }}" alt="" width="360" height="450" loading="lazy"><i class="shine"></i></span>@endif
                @if ($state === 'missed')<img class="chain" src="{{ $file('chain.webp') }}" alt="" width="360" height="450">@endif</div>
            @if ($state === 'ready')
                <form method="post" action="{{ $preview === null ? route('seasons.calendar.open', ['day' => $day]) : '' }}">@csrf<button type="submit" data-day="{{ $day }}">{{ $t('Open door :day', ['day' => $day]) }}</button></form>
                <p class="cap" aria-hidden="true"><strong>{{ $day === $today ? $t('Open today') : $t('Still open') }}</strong></p>
            @elseif ($state === 'open')
                <button type="button" data-see="{{ $day }}" data-card="{{ json_encode($card) }}">{{ $t('Door :day: :gift. See it again', ['day' => $day, 'gift' => $card['name']]) }}</button>
                <p class="cap" aria-hidden="true"><i class="pip"></i><span>{{ $card['value'] ?: $card['name'] }}</span></p>
            @else
                <p class="cap"><span class="sr">{{ $t('Door :day', ['day' => $day]) }}: </span>@if ($state === 'missed'){{ $t('Missed') }}@elseif ($day === 24){{ $t('Christmas Eve') }}@else<span class="sr">{{ $t('Opens on December :day', ['day' => $day]) }}</span><span aria-hidden="true">{{ $t('Dec :day', ['day' => $day]) }}</span>@endif</p>
            @endif
        </li>
        @endforeach
    </ol>
</section>

<aside class="side" data-live="side">
    <section class="panel now" aria-label="{{ $t('Now') }}">
        @if ($first !== null)<h2>{{ $first === 24 && $today === 24 ? $t('It is Christmas Eve') : $t('Door :day is waiting', ['day' => $first]) }}</h2><a class="go" href="#door-{{ $first }}" data-open="{{ $first }}">{{ $t('Open door :day', ['day' => $first]) }}</a>@endif
        @if ($left !== null)<p class="next">{{ $t('Next door in') }}</p><time data-left="{{ $left }}">{{ $clock($left) }}</time><div class="day" aria-hidden="true"><i style="--d:{{ round(1 - $left / 86400, 4) }}"></i></div>@elseif ($first === null)<h2>{{ $lit === 24 ? $t('Merry Christmas!') : ($today === 0 ? $t('See you in December') : $t('That was the last door')) }}</h2>@endif
    </section>
    <section class="panel haul" aria-labelledby="found"><h2 id="found">{{ $t('Your gifts') }} <span>{{ $lit }}</span></h2>
        @if ($discount !== null)<p class="wait">{{ $discount }} {{ $t('No code needed.') }}</p>@endif
        @if ($cards === [])<p class="empty">{{ $t('Open a door, and what you get shows here.') }}</p>@else
        <ul tabindex="0" aria-label="{{ $t('Your gifts') }}">@foreach ($cards as $card)
            <li data-rarity="{{ $card['rarity'] }}"><span class="no">{{ $card['day'] }}</span><img src="{{ $gift($card['type']) }}" alt="" width="40" height="40" loading="lazy">
                <div><strong>{{ $card['name'] }}</strong>@if ($card['value'] !== '')<span>{{ $card['value'] }}</span>@endif
                    @if ($card['code'] !== '')<p class="code"><code>{{ $card['code'] }}</code><button type="button" data-copy="{{ $card['code'] }}" data-done="{{ $t('Copied') }}">{{ $t('Copy code') }}</button></p>@endif
                    @if ($card['link'] !== '')<a href="{{ $card['link'] }}" target="_blank" rel="noopener noreferrer">{{ $card['linkText'] }}</a>@endif</div>
                <em><i class="pip" aria-hidden="true"></i>{{ $card['rarityName'] }}</em></li>
        @endforeach</ul>@endif
    </section>
    <section class="panel odds" aria-labelledby="odds"><h2 id="odds">{{ $t('The odds') }}</h2>
        <dl>@foreach (Calendar::RARITIES as $key => $name)<div data-rarity="{{ $key }}" style="--v:{{ $odds[$key] }}"><dt><i class="pip" aria-hidden="true"></i>{{ $t($name) }}</dt><dd>{{ str_replace('.', $t('.'), (string) (float) $odds[$key]) }}%</dd></div>@endforeach</dl>
        @if ($limited ?? false)<p>{{ $t('Some gifts have a limit, so the odds can change during December.') }}</p>@endif
        <p>{{ $t('How the 24 doors are shared out by rarity. The gifts are set before December, the same for everyone; a surprise door draws when you open it.') }}@if ($rules['eve_rare']) {{ $t('Door 24 draws only Rare or better.') }}@endif</p></section>
</aside>
</main>
</div>

<dialog class="stage" aria-labelledby="gift-name" data-lost="{{ $t('The connection was lost. Your door is safe: the page shows whether it opened.') }}" data-next="{{ $t('Open door :day') }}">
    <canvas aria-hidden="true"></canvas>
    <div class="set" aria-hidden="true"><i class="ring r1"></i><i class="ring r2"></i>
        <div class="gate"><i class="halo"></i><img class="frame" alt=""><i class="in"></i><span class="leaf"><img alt=""></span><span class="leaf half"><img alt=""></span><i class="seam"></i></div>
        <div class="prize"><img class="rank" alt=""><img class="icon" alt=""><img class="icon two" alt=""><b></b></div></div>
    <i class="flash" aria-hidden="true"></i>
    <div class="told" aria-live="polite"><p class="rarity"><span class="pips" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></span><span class="name"></span></p><h2 id="gift-name" tabindex="-1"></h2><p class="value"></p><p class="text"></p><p class="got"></p>
        <p class="code" hidden><code></code><button type="button" data-copy="" data-done="{{ $t('Copied') }}">{{ $t('Copy code') }}</button></p>
        <p class="more" hidden><a target="_blank" rel="noopener noreferrer"></a></p></div>
    <div class="do"><button type="button" class="next-door" hidden></button><button type="button" class="done">{{ $t('Back to the calendar') }}</button><button type="button" class="pass">{{ $t('Skip') }}</button></div>
</dialog>
</body>
</html>
