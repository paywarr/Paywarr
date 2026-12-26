{{-- What a shop with media servers adds to the dashboard (docs/media-experience.md). Without them each part is empty and nothing is drawn. media/more puts titles on their days (components/river). --}}
@php($media = (require base_path('themes/paywarr/data/media.php'))())
{{-- The invoice the page's top already asks for is not asked for again, unless it is overdue. --}}
@php($media['actions'] = array_filter($media['actions'], fn ($do) => $do[3] !== 'warning' || ($do[2][1] ?? null) !== ($nextDue['url'] ?? '')))
@php($t = '\Paymenter\Extensions\Servers\Paywarr\Paywarr::t')
@foreach(array_slice($media['notices'], 0, 2) as $notice)
<p class="nv-word" data-tone="warning"><b>{{ $notice['title'] }}</b> {{ Str::limit($notice['text'], 160) }}</p>
@endforeach
@foreach(array_slice($media['planned'], 0, 1) as $notice)
<p class="nv-word"><b>{{ $notice['title'] }}</b> {{ date('j M, H:i', $notice['starts']) }}</p>
@endforeach
{{-- Where media/more puts the title to go on with. --}}
<div id="nv-stopped"></div>
@if($media['actions'] || $media['checklist'])
<div class="nv-grid nv-even">
    @if($media['actions'])
    <section class="nv-pane" aria-labelledby="nv-todo">
        <header><h2 id="nv-todo">{{ __('For you to do') }}</h2></header>
        <ul class="nv-do">@foreach($media['actions'] as [, $text, $link, $tone])<li data-tone="{{ $tone }}"><span>{{ $text }}</span>@if($link)<a class="nv-btn is-small" href="{{ $link[1] }}">{{ $link[0] }}</a>@endif</li>@endforeach</ul>
    </section>
    @endif
    @if($media['checklist'])
    <section class="nv-pane" aria-labelledby="nv-start">
        <header><h2 id="nv-start">{{ $t('Getting started') }}</h2>@if($media['checklistClose'])@include('parts.media.dismiss', ['url' => $media['checklistClose']])@endif</header>
        <ol class="nv-do">@foreach($media['checklist'] as [$text, $ready, $url])<li @class(['is-done' => $ready])><a href="{{ $url }}">{{ $text }}@if($ready)<span class="sr-only"> ({{ __('done') }})</span>@endif</a></li>@endforeach</ol>
    </section>
    @endif
</div>
@endif
@include('parts.media.later', ['url' => $media['later']])
@if($media['links'])
<nav class="nv-ways" aria-label="{{ __('Shortcuts') }}">@foreach(array_filter($media['links']) as $link)<a href="{{ $link[1] }}">{{ $link[0] }}</a>@endforeach</nav>
@endif
@if($media['community'])
<ul class="nv-gifts">
    @foreach($media['community'] as $row)
    <li class="nv-pane">
        <h3>{{ $row['title'] }}</h3>
        <p>{{ $row['text'] }}@if($row['note'] ?? '') <b>{{ $row['note'] }}</b>@endif</p>
        @isset($row['percent'])<span class="nv-bar" aria-hidden="true"><i style="width: {{ (int) $row['percent'] }}%"></i></span>@endisset
        @isset($row['code'])<p class="nv-code">{{ $row['code'] }}</p>@endisset
        <a class="nv-go" href="{{ $row['button'][1] }}">{{ $row['button'][0] }}</a>
    </li>
    @endforeach
</ul>
@endif
