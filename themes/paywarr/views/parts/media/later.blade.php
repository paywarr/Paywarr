{{-- What the media servers know, fetched after the page has shown; the design's media/more draws it. $url: "later" of data/media.php. The design's loading state goes in $slot. --}}
@if($url)
{{-- In Theme Studio's preview the parts show the draft too. --}}
@php($draft = request()->query('theme-studio'))
<div class="pw-later" id="pw-later" data-src="{{ $url . (is_string($draft) ? '?' . http_build_query(['theme-studio' => $draft]) : '') }}" aria-busy="true">
    <div class="pw-later-wait" aria-hidden="true">{!! $slot ?? '' !!}</div>
</div>
<script>
(function () {
    var box = document.getElementById('pw-later');
    if (!box || box.dataset.asked) return;
    box.dataset.asked = '1';
    var done = function (html) {
        box.innerHTML = html;
        // A part that belongs higher up says where: data-place="ID" takes over what that element holds.
        box.querySelectorAll('[data-place]').forEach(function (part) {
            var place = document.getElementById(part.dataset.place);
            if (place) place.replaceChildren(part); else part.remove();
        });
        document.querySelectorAll('[data-studio-media]').forEach(function (place) {
            if (!place.firstElementChild) place.textContent = @js(__('Unavailable'));
        });
        box.removeAttribute('aria-busy');
        box.dispatchEvent(new CustomEvent('paywarr:media', {bubbles: true}));
    };
    fetch(box.dataset.src, {credentials: 'same-origin', headers: {Accept: 'text/html'}})
        .then(function (answer) { return answer.ok ? answer.text() : ''; }).then(done).catch(function () { done(''); });
})();
</script>
@endif
