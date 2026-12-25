{{-- What a shop with media servers adds to the dashboard (docs/media-experience.md). Without them each part is empty and nothing is drawn. --}}
@php($media = (require base_path('themes/paywarr/data/media.php'))())
@php($t = '\Paymenter\Extensions\Servers\Paywarr\Paywarr::t')
@php($tones = ['danger' => 'error', 'warning' => 'warning'])
@foreach(array_slice($media['notices'], 0, 2) as $notice)
<p class="cr-note" data-tone="warning"><x-ri-alert-line aria-hidden="true" /><span><b>{{ $notice['title'] }}</b> {{ Str::limit($notice['text'], 160) }}</span></p>
@endforeach
@foreach(array_slice($media['planned'], 0, 1) as $notice)
<p class="cr-note"><x-ri-time-line aria-hidden="true" /><span><b>{{ $notice['title'] }}</b> {{ date('j M, H:i', $notice['starts']) }}</span></p>
@endforeach
@if($media['links'])
<nav class="cr-quick" aria-label="{{ __('Shortcuts') }}">
    @foreach(['requests' => 'ri-add-circle-line', 'stats' => 'ri-bar-chart-line', 'devices' => 'ri-device-line', 'help' => 'ri-question-line', 'report' => 'ri-error-warning-line', 'discord' => 'ri-discord-line'] as $key => $icon)
    @if($link = $media['links'][$key] ?? null)<a href="{{ $link[1] }}"><x-dynamic-component :component="$icon" aria-hidden="true" />{{ $link[0] }}</a>@endif
    @endforeach
</nav>
@endif
@if($media['actions'] || $media['checklist'])
<div @class(['cr-sec', 'cr-half' => $media['actions'] && $media['checklist']])>
    @if($media['actions'])
    <section class="cr-pane" aria-labelledby="cr-todo">
        <h2 class="cr-h" id="cr-todo">{{ __('For you to do') }}</h2>
        <ul class="cr-do">@foreach($media['actions'] as [, $text, $link, $tone])<li><i class="cr-led" data-tone="{{ $tones[$tone] ?? 'info' }}" aria-hidden="true"></i><span>{{ $text }}</span>@if($link)<a class="cr-btn cr-sm" href="{{ $link[1] }}">{{ $link[0] }}</a>@endif</li>@endforeach</ul>
    </section>
    @endif
    @if($media['checklist'])
    @php($done = count(array_filter(array_column($media['checklist'], 1))))
    <section class="cr-pane" aria-labelledby="cr-start">
        <header class="cr-sec-h"><h2 class="cr-h" id="cr-start">{{ $t('Getting started') }}</h2>@if($media['checklistClose']) @include('parts.media.dismiss', ['url' => $media['checklistClose']]) @endif</header>
        <x-cells :of="count($media['checklist'])" :in="$done" :now="$done" />
        <ol class="cr-do">@foreach($media['checklist'] as [$text, $ready, $url])<li @class(['cr-done' => $ready])>@if($ready)<x-ri-check-line aria-hidden="true" />@else<i class="cr-led" data-tone="info" aria-hidden="true"></i>@endif<a href="{{ $url }}">{{ $text }}</a></li>@endforeach</ol>
    </section>
    @endif
</div>
@endif
@include('parts.media.later', ['url' => $media['later'], 'slot' => '<div class="cr-wait"><i class="cr-pane"></i><i class="cr-pane"></i><i class="cr-pane"></i><i class="cr-pane"></i></div>'])
@if($media['community'])
<ul class="cr-once cr-sec">
    @foreach($media['community'] as $row)
    <li class="cr-tile cr-pane">
        <h3>{{ $row['title'] }}</h3>
        <p>{{ $row['text'] }}@if($row['note'] ?? '')<br><b>{{ $row['note'] }}</b>@endif</p>
        @isset($row['percent'])<x-cells :of="20" :in="(int) round($row['percent'] / 5)" />@endisset
        @isset($row['code'])<p class="cr-code">{{ $row['code'] }}</p>@endisset
        <a class="cr-btn cr-sm" href="{{ $row['button'][1] }}">{{ $row['button'][0] }}</a>
    </li>
    @endforeach
</ul>
@endif
