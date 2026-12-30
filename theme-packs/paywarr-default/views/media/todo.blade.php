{{-- What a customer has left to do at the media servers. Nothing for a shop without them. --}}
@php($t = '\Paymenter\Extensions\Servers\Paywarr\Paywarr::t')
@if($media['actions'] || $media['checklist'])
<div class="pd-two is-even pd-part">
    @if($media['actions'])
    <section class="pd-card" aria-labelledby="pd-todo"><header class="pd-ch"><h2 id="pd-todo">{{ __('For you to do') }}</h2></header>
        <ul class="pd-rows">@foreach($media['actions'] as [, $text, $link, $tone])<li><span class="pd-grow">{{ $text }}</span>@if($link)<a class="pd-btn is-flat" href="{{ $link[1] }}">{{ $link[0] }}</a>@endif</li>@endforeach</ul>
    </section>
    @endif
    @if($media['checklist'])
    <section class="pd-card" aria-labelledby="pd-start"><header class="pd-ch"><h2 id="pd-start">{{ $t('Getting started') }}</h2>@if($media['checklistClose'])@include('parts.media.dismiss', ['url' => $media['checklistClose']])@endif</header>
        <ol class="pd-check">@foreach($media['checklist'] as [$text, $ready, $url])<li @class(['is-done' => $ready])><i aria-hidden="true">@if($ready)<x-ri-check-line />@endif</i><a href="{{ $url }}">{{ $text }}@if($ready)<span class="sr-only"> ({{ __('done') }})</span>@endif</a></li>@endforeach</ol>
    </section>
    @endif
</div>
@endif
