{{-- The period's part of My stats, asked for once the page shows. $url: GET /stats/period. --}}
<section id="ps-period" class="ps-card ps-wait" aria-busy="true" data-src="{{ $url }}">
    <p class="ps-muted" role="status">{{ $t('Reading what you watched') }}</p>
    <noscript><a class="ps-more" href="{{ $url }}">{{ $t('See your numbers') }}</a></noscript>
</section>
<script>
(function () {
    var box = document.getElementById('ps-period');
    if (!box || box.dataset.asked) return;
    box.dataset.asked = '1';
    var failed = @json($t('Your statistics can\'t be loaded right now. Please try again later.'));
    fetch(box.dataset.src, {credentials: 'same-origin', headers: {Accept: 'text/html'}})
        .then(function (answer) { if (!answer.ok) throw 0; return answer.text(); })
        .then(function (html) { box.outerHTML = html; })
        .catch(function () { box.removeAttribute('aria-busy'); box.firstElementChild.textContent = failed; });
})();
</script>
