{{-- Watch. $media: app('wizarr.media') (docs/media-experience.md); $more: the address of the parts that ask the media servers (watch-more), null without a
    running subscription; $search: the requests page, null when the customer cannot ask for titles; $shop: the shop. --}}
@php
    $servers = array_merge([], ...array_map(fn ($row) => array_map(fn ($server) => $server + ['for' => $row['name']], $row['servers']), array_filter($media['services'], fn ($row) => !$row['extra'])));
@endphp
<div id="paywarr-watch" class="container mt-14">
<style>{!! file_get_contents(base_path('extensions/Servers/Paywarr/resources/watch.css')) . \Paymenter\Extensions\Servers\Paywarr\RequestSteps::CSS !!}</style>
<header class="wa-head">
    <h1>{{ $title }}</h1>
    @if($search)
    <form role="search" method="get" action="{{ $search }}">
        <input type="search" name="q" minlength="2" maxlength="100" required aria-label="{{ $t('Search for a movie or show') }}" placeholder="{{ $t('Search for a movie or show') }}">
        <button type="submit">{{ $t('Search') }}</button>
    </form>
    @endif
</header>
@if(view()->exists('components.places-under'))
    <x-dynamic-component component="places-under" key="watch" />
@endif
@if($servers)
<section class="wa-servers" aria-labelledby="wa-servers">
    <h2 id="wa-servers">{{ $t('Your servers') }}</h2>
    <ul>
        @foreach($servers as $server)
        @php($way = $server['open'] ?? $server['create'])
        <li>
            <span><b>{{ $server['name'] }}</b><small>{{ implode(', ', array_filter([ucfirst($server['type']) !== $server['name'] ? ucfirst($server['type']) : '', implode(', ', $server['users']), $server['for']])) }}</small></span>
            @if($server['up'] !== null)<span class="wa-up" data-up="{{ $server['up'] ? 'yes' : 'no' }}">{{ $server['up'] ? $t('Running') : $t('Down') }}</span>@endif
            @if($way)
                <a href="{{ $way['url'] }}" @if($server['open']) target="_blank" rel="noopener" @endif>{{ $way['label'] }}</a>
            @else
                <small>{{ $server['users'] ? $t('No customer link is available. Check your subscription or contact support.') : $t('Check your subscription to set up access.') }}</small>
            @endif
        </li>
        @endforeach
    </ul>
</section>
@endif
@if($more)
<div id="wa-more" aria-busy="true" data-src="{{ $more }}">
    <p class="wa-note" role="status">{{ $t('Asking your servers') }}</p>
    <noscript><a href="{{ $more }}">{{ $t('See what they answer') }}</a></noscript>
</div>
<script>
(function () {
    var box = document.getElementById('wa-more');
    if (!box || box.dataset.asked) return;
    box.dataset.asked = '1';
    var failed = @json($t('Your servers can\'t be asked right now. Try again shortly.'));
    fetch(box.dataset.src, {credentials: 'same-origin', headers: {Accept: 'text/html'}})
        .then(function (answer) { if (!answer.ok) throw 0; return answer.text(); })
        .then(function (html) { box.removeAttribute('aria-busy'); box.innerHTML = html; })
        .catch(function () { box.removeAttribute('aria-busy'); box.firstElementChild.textContent = failed; });
})();
</script>
@elseif(!$servers)
<div class="wa-note"><p>{{ $t('There is nothing to watch here yet. It comes with a subscription to a media server.') }}</p><a href="{{ $shop }}">{{ $t('See subscriptions') }}</a></div>
@endif
</div>
