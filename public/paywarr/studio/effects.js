// Movement a shop owner put on a part. The page is whole without this file, and it starts nothing for people who asked their device for less.
const less = matchMedia('(prefers-reduced-motion: reduce)');
const still = () => less.matches || document.documentElement.hasAttribute('data-pw-still');
let seen;

function count(part) {
    for (const figure of part.querySelectorAll('[data-count]')) {
        // Only the first run of digits moves, so money and words around it stay as they were written.
        const text = figure.textContent, match = text.match(/\d+/);
        if (!match || figure.dataset.counted) continue;
        figure.dataset.counted = '1';
        const to = Number(match[0]), start = performance.now();
        // The real figure is what a screen reader has all the way.
        figure.setAttribute('aria-label', text);
        const step = now => {
            const at = Math.min(1, (now - start) / 900);
            figure.textContent = at < 1 ? text.replace(match[0], String(Math.round(to * (1 - (1 - at) ** 3))).padStart(match[0].length, match[0][0] === '0' ? '0' : '')) : text;
            if (at < 1) requestAnimationFrame(step);
        };
        requestAnimationFrame(step);
    }
}

function start() {
    seen?.disconnect();
    document.documentElement.classList.toggle('pw-studio-moves', !still());
    if (still()) return;
    seen = new IntersectionObserver(entries => {
        for (const {isIntersecting, target} of entries) {
            if (!isIntersecting) continue;
            seen.unobserve(target);
            target.classList.add('is-here');
            if (target.dataset.effect === 'count') count(target);
        }
    }, {threshold: .15});
    document.querySelectorAll('[data-effect]').forEach(part => seen.observe(part));
}

document.addEventListener('pointermove', event => {
    const part = event.target.closest?.('[data-effect="glow"]');
    if (!part || still()) return;
    const box = part.getBoundingClientRect();
    part.style.setProperty('--pw-x', `${event.clientX - box.left}px`);
    part.style.setProperty('--pw-y', `${event.clientY - box.top}px`);
}, {passive: true});
document.addEventListener('livewire:navigated', start);
document.addEventListener('paywarr:media', start);
window.addEventListener('paywarr:still', start);
less.addEventListener('change', start);
start();
