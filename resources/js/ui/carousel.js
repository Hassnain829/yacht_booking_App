/**
 * Scroll-snap carousels: [data-carousel] > [data-track] (+ optional [data-prev], [data-next],
 * [data-counter] "01 / 06", [data-progress] bar). Native scrolling, so touch/trackpad just work.
 * The carousel keeps a current slide (10.A): arrows and autoplay move it one by one (after the last, back to the
 * first); the [data-slide] that is current gets .is-active. The track slides a page at a time: the highlight walks
 * the cards in view (1, 2, 3), then the next page slides in (4, 5, 6). [data-autoplay="2000"] moves on by itself, without pausing
 * on hover, clicks, touch or focus (it only idles while off screen or in a background tab).
 */
export function initCarousels(root = document) {
    root.querySelectorAll('[data-carousel]').forEach((carousel) => {
        const track = carousel.querySelector('[data-track]');
        if (!track || carousel.dataset.bound) return;
        carousel.dataset.bound = '1';

        const items = () => Array.from(track.children);
        const step = () => {
            const first = items()[0];
            return first ? first.getBoundingClientRect().width + (parseFloat(getComputedStyle(track).columnGap) || 24) : 300;
        };
        const counter = carousel.querySelector('[data-counter]');
        const progress = carousel.querySelector('[data-progress]');
        const slides = () => Array.from(track.querySelectorAll('[data-slide]'));
        let current = 0;
        let userUntil = 0; // while the visitor scrolls by hand, the scroll position decides the current slide

        const paint = () => {
            const count = items().length;
            if (counter) counter.textContent = `${String(current + 1).padStart(2, '0')} / ${String(count).padStart(2, '0')}`;
            if (progress) progress.style.width = `${Math.max(12, ((current + 1) / Math.max(1, count)) * 100)}%`;
            // [data-slide] (10.A): the current slide is .is-active — the dark review card, starting with the first.
            slides().forEach((slide, index) => slide.classList.toggle('is-active', index === current));
        };
        const goTo = (index) => {
            const count = items().length;
            if (!count) return;
            current = (index + count) % count;
            // Page by page: the highlight walks the cards in view; the track only slides when it reaches the next page.
            const perPage = Math.max(1, Math.round(track.clientWidth / step()));
            const max = track.scrollWidth - track.clientWidth;
            const left = Math.min(max, Math.floor(current / perPage) * perPage * step());
            if (Math.abs(track.scrollLeft - left) > 2) track.scrollTo({ left, behavior: 'smooth' });
            paint();
        };

        carousel.querySelector('[data-prev]')?.addEventListener('click', () => goTo(current - 1));
        carousel.querySelector('[data-next]')?.addEventListener('click', () => goTo(current + 1));
        for (const type of ['wheel', 'touchstart', 'pointerdown']) {
            track.addEventListener(type, () => (userUntil = Date.now() + 900), { passive: true });
        }
        track.addEventListener('scroll', () => {
            if (Date.now() > userUntil) return;
            userUntil = Date.now() + 900;
            requestAnimationFrame(() => {
                const max = track.scrollWidth - track.clientWidth;
                const at = track.scrollLeft >= max - 4 ? items().length - 1 : Math.round(track.scrollLeft / step());
                if (at !== current) {
                    current = at;
                    paint();
                }
            });
        }, { passive: true });
        paint();

        const delay = Number(carousel.dataset.autoplay || 0);
        if (delay > 0) {
            // Never paused by hover, clicks, touch or focus (the user's choice): an arrow click moves at once and the
            // clock starts again, so the next move comes `delay` ms later. It only idles while nobody can see it
            // (scrolled off screen or a background tab) and carries on from the same card.
            let timer = null;
            let visible = false;
            const start = () => {
                clearInterval(timer);
                timer = visible && !document.hidden ? setInterval(() => goTo(current + 1), delay) : null;
            };
            carousel.querySelector('[data-prev]')?.addEventListener('click', start);
            carousel.querySelector('[data-next]')?.addEventListener('click', start);
            document.addEventListener('visibilitychange', start);
            new IntersectionObserver(([entry]) => {
                visible = entry.isIntersecting;
                start();
            }, { threshold: 0.2 }).observe(carousel);
        }
    });
}
