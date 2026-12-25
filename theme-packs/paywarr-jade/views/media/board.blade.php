{{-- What a shop with media servers adds under the desk (docs/media-experience.md). Without them each part is empty and nothing is drawn. --}}
@php($t = '\Paymenter\Extensions\Servers\Paywarr\Paywarr::t')
@php($media = (require base_path('themes/paywarr/data/media.php'))())
@if(empty($around))
{{-- In the shop's own arrangement the desk has the servers alone. --}}
@php($servers = collect($media['services'])->reject(fn ($row) => $row['extra'])->flatMap(fn ($row) => $row['servers'])->take(6))
@if($servers->isNotEmpty())
<div class="jd-desk jd-well has-servers">
    <div class="jd-keys" role="radiogroup" aria-label="{{ __('Your servers') }}">@include('media.keys')</div>
    <div class="jd-stages">@include('media.stages')</div>
</div>
@endif
@endif
@foreach(array_slice($media['notices'], 0, 2) as $notice)
<p class="jd-plate jd-word" data-tone="warning"><x-mark tone="warning" /><span><b>{{ $notice['title'] }}</b> {{ Str::limit($notice['text'], 160) }}</span></p>
@endforeach
@foreach(array_slice($media['planned'], 0, 1) as $notice)
<p class="jd-plate jd-word"><x-mark /><span><b>{{ $notice['title'] }}</b> {{ date('j M, H:i', $notice['starts']) }}</span></p>
@endforeach
@if($media['actions'])
<section class="jd-plate jd-pad" aria-labelledby="jd-todo">
    <header class="jd-top"><h2 id="jd-todo">{{ __('For you to do') }}</h2></header>
    <ul class="jd-jobs">@foreach($media['actions'] as [, $text, $link, $tone])<li data-tone="{{ $tone }}"><span>{{ $text }}</span>@if($link)<a class="jd-btn is-small" href="{{ $link[1] }}">{{ $link[0] }}</a>@endif</li>@endforeach</ul>
</section>
@endif
@if($media['checklist'])
<section class="jd-plate jd-pad" aria-labelledby="jd-begin">
    <header class="jd-top"><h2 id="jd-begin">{{ $t('Getting started') }}</h2>@if($media['checklistClose'])@include('parts.media.dismiss', ['url' => $media['checklistClose']])@endif</header>
    <ol class="jd-jobs">@foreach($media['checklist'] as [$text, $ready, $url])<li @class(['is-done' => $ready])><a href="{{ $url }}">{{ $text }}@if($ready)<span class="sr-only"> ({{ __('done') }})</span>@endif</a></li>@endforeach</ol>
</section>
@endif
@include('parts.media.later', ['url' => $media['later']])
@if($media['links'])
<nav class="jd-turns" aria-label="{{ __('Shortcuts') }}">@foreach(array_filter($media['links']) as $link)<a class="jd-link" href="{{ $link[1] }}">{{ $link[0] }}</a>@endforeach</nav>
@endif
@if($media['community'])
<ul class="jd-gifts">
    @foreach($media['community'] as $row)
    <li class="jd-plate jd-pad">
        <h3>{{ $row['title'] }}</h3>
        <p>{{ $row['text'] }}@if($row['note'] ?? '') <b>{{ $row['note'] }}</b>@endif</p>
        @isset($row['percent'])<span class="jd-track" style="--jd-p: {{ (int) $row['percent'] }}%" aria-hidden="true"></span>@endisset
        @isset($row['code'])<p class="jd-code">{{ $row['code'] }}</p>@endisset
        <a class="jd-link" href="{{ $row['button'][1] }}">{{ $row['button'][0] }}</a>
    </li>
    @endforeach
</ul>
@endif
