{{-- What a shop with media servers adds to the dashboard (docs/media-experience.md). Without them each part is empty and nothing is drawn. --}}
@php($media = (require base_path('themes/paywarr/data/media.php'))())
{{-- The invoice the page's top already asks for is not asked for again, unless it is overdue. --}}
@php($media['actions'] = array_filter($media['actions'], fn ($do) => $do[3] !== 'warning' || ($do[2][1] ?? null) !== ($nextDue['url'] ?? '')))
@php($t = '\Paymenter\Extensions\Servers\Paywarr\Paywarr::t')
@foreach(array_slice($media['notices'], 0, 2) as $notice)
<p class="mr-word" data-tone="warning"><span class="mr-dot" aria-hidden="true"></span><span><b>{{ $notice['title'] }}</b> {{ Str::limit($notice['text'], 160) }}</span></p>
@endforeach
@foreach(array_slice($media['planned'], 0, 1) as $notice)
<p class="mr-word"><span class="mr-dot" aria-hidden="true"></span><span><b>{{ $notice['title'] }}</b> {{ date('j M, H:i', $notice['starts']) }}</span></p>
@endforeach
@if($media['actions'] || $media['checklist'])
<div class="mr-pair">
    @if($media['actions'])
    <section class="mr-panel" aria-labelledby="mr-todo">
        <header class="mr-panel-head"><h2 id="mr-todo">{{ __('For you to do') }}</h2></header>
        <ul class="mr-do">@foreach($media['actions'] as [, $text, $link, $tone])<li><span class="mr-dot" data-tone="{{ $tone }}" aria-hidden="true"></span><span>{{ $text }}</span>@if($link)<a class="mr-button is-small" href="{{ $link[1] }}">{{ $link[0] }}</a>@endif</li>@endforeach</ul>
    </section>
    @endif
    @if($media['checklist'])
    <section class="mr-panel" aria-labelledby="mr-start">
        <header class="mr-panel-head"><h2 id="mr-start">{{ $t('Getting started') }}</h2>@if($media['checklistClose'])@include('parts.media.dismiss', ['url' => $media['checklistClose']])@endif</header>
        <ol class="mr-do">@foreach($media['checklist'] as [$text, $ready, $url])<li @class(['is-done' => $ready])><x-moon :light="$ready ? 100 : 0" /><a href="{{ $url }}">{{ $text }}@if($ready)<span class="sr-only"> ({{ __('done') }})</span>@endif</a></li>@endforeach</ol>
    </section>
    @endif
</div>
@endif
@include('parts.media.later', ['url' => $media['later']])
@if($media['links'])
<nav class="mr-ways" aria-label="{{ __('Shortcuts') }}">@foreach(array_filter($media['links']) as $link)<a href="{{ $link[1] }}">{{ $link[0] }}</a>@endforeach</nav>
@endif
@if($media['community'])
<ul class="mr-gifts">
    @foreach($media['community'] as $row)
    <li class="mr-panel">
        <h3>{{ $row['title'] }}</h3>
        <p>{{ $row['text'] }}@if($row['note'] ?? '') <b>{{ $row['note'] }}</b>@endif</p>
        @isset($row['percent'])<span class="mr-meter" role="presentation"><span style="--p: {{ $row['percent'] / 100 }}"></span></span>@endisset
        @isset($row['code'])<p class="mr-code">{{ $row['code'] }}</p>@endisset
        <a class="mr-text-link" href="{{ $row['button'][1] }}">{{ $row['button'][0] }}</a>
    </li>
    @endforeach
</ul>
@endif
