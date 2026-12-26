{{-- What a shop with media servers adds to the dashboard (docs/media-experience.md). Without them each part is empty and nothing is drawn. --}}
@php($media = (require base_path('themes/paywarr/data/media.php'))())
{{-- The invoice the page's top already asks for is not asked for again, unless it is overdue. --}}
@php($media['actions'] = array_filter($media['actions'], fn ($do) => $do[3] !== 'warning' || ($do[2][1] ?? null) !== ($nextDue['url'] ?? '')))
@php($t = '\Paymenter\Extensions\Servers\Paywarr\Paywarr::t')
{{-- In the shop's own arrangement there is no page around this with places for what comes later. --}}
@if($media['later'] && empty($around))<div class="em-slot" id="em-tix"></div>@endif
@foreach(array_slice($media['notices'], 0, 2) as $notice)
<p class="em-card em-word" data-tone="warning"><b>{{ $notice['title'] }}</b> {{ Str::limit($notice['text'], 160) }}</p>
@endforeach
@foreach(array_slice($media['planned'], 0, 1) as $notice)
<p class="em-card em-word"><b>{{ $notice['title'] }}</b> {{ date('j M, H:i', $notice['starts']) }}</p>
@endforeach
@if($media['actions'] || $media['checklist'])
<div class="em-duo is-even">
@if($media['actions'])
<section class="em-card" aria-labelledby="em-todo">
    <header><h2 id="em-todo">{{ __('For you to do') }}</h2></header>
    <ul class="em-do">@foreach($media['actions'] as [, $text, $link, $tone])<li data-tone="{{ $tone }}"><span>{{ $text }}</span>@if($link)<a class="em-btn is-small" href="{{ $link[1] }}">{{ $link[0] }}</a>@endif</li>@endforeach</ul>
</section>
@endif
@if($media['checklist'])
<section class="em-card" aria-labelledby="em-start">
    <header><h2 id="em-start">{{ $t('Getting started') }}</h2>@if($media['checklistClose'])@include('parts.media.dismiss', ['url' => $media['checklistClose']])@endif</header>
    <ol class="em-do">@foreach($media['checklist'] as [$text, $ready, $url])<li @class(['is-done' => $ready])><a href="{{ $url }}">{{ $text }}@if($ready)<span class="sr-only"> ({{ __('done') }})</span>@endif</a></li>@endforeach</ol>
</section>
@endif
</div>
@endif
@include('parts.media.later', ['url' => $media['later']])
@if($media['links'])
<nav class="em-ways" aria-label="{{ __('Shortcuts') }}">@foreach(array_filter($media['links']) as $link)<a class="em-go" href="{{ $link[1] }}">{{ $link[0] }}</a>@endforeach</nav>
@endif
@if($media['community'])
<ul class="em-gifts">
    @foreach($media['community'] as $row)
    <li class="em-card">
        <h3>{{ $row['title'] }}</h3>
        <p>{{ $row['text'] }}@if($row['note'] ?? '') <b>{{ $row['note'] }}</b>@endif</p>
        @isset($row['percent'])<span class="em-heat-line" aria-hidden="true"><i style="width: {{ (int) $row['percent'] }}%"></i></span>@endisset
        @isset($row['code'])<p class="em-code">{{ $row['code'] }}</p>@endisset
        <a class="em-go" href="{{ $row['button'][1] }}">{{ $row['button'][0] }}</a>
    </li>
    @endforeach
</ul>
@endif
