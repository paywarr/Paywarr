{{-- What the media servers know, fetched after the page has shown; the design's media/more draws it. $url: "later" of data/media.php. The design's loading state goes in $slot. --}}
@if($url)
<div class="pw-later" id="pw-later" data-src="{{ $url }}" aria-busy="true">
    <div class="pw-later-wait" aria-hidden="true">{!! $slot ?? '' !!}</div>
</div>
<script>
(function () {
    var box = document.getElementById('pw-later');
    if (!box || box.dataset.asked) return;
    box.dataset.asked = '1';
    var done = function (html) {
        box.innerHTML = html;
        box.removeAttribute('aria-busy');
        box.dispatchEvent(new CustomEvent('paywarr:media', {bubbles: true}));
    };
    fetch(box.dataset.src, {credentials: 'same-origin', headers: {Accept: 'text/html'}})
        .then(function (answer) { return answer.ok ? answer.text() : ''; }).then(done).catch(function () { done(''); });
})();
</script>
@endif
