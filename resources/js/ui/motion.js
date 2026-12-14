/**
 * Scroll-driven touches (Phase 10.A, D33 motion rule):
 *  - [data-steps]: "How it works" — sets --progress (0…1) as the section passes the middle of the screen, and marks
 *    each [data-step] .is-active in turn. With reduced motion, everything is shown at once.
 *  - [data-parallax="0.15"]: moves the element slowly against the scroll (big motion: off with reduced motion).
 *  - [data-occasion-preview]: hovering / focusing an item [data-preview-src] swaps the preview image (crossfade).
 */
const reduced = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

export function initMotion(root = document) {
    const steps = [...root.querySelectorAll('[data-steps]')];
    const parallax = [...root.querySelectorAll('[data-parallax]')];

    if (reduced()) {
        steps.forEach((section) => {
            section.style.setProperty('--progress', '1');
            section.querySelectorAll('[data-step]').forEach((s) => s.classList.add('is-active'));
        });
    } else if (steps.length || parallax.length) {
        let ticking = false;
        const update = () => {
            ticking = false;
            const vh = window.innerHeight;
            for (const section of steps) {
                const r = section.getBoundingClientRect();
                const progress = Math.min(1, Math.max(0, (vh * 0.7 - r.top) / (r.height * 0.6)));
                section.style.setProperty('--progress', progress.toFixed(3));
                const items = section.querySelectorAll('[data-step]');
                items.forEach((item, i) => item.classList.toggle('is-active', progress >= (i + 0.35) / items.length || progress >= 0.999));
            }
            for (const el of parallax) {
                const r = el.parentElement.getBoundingClientRect();
                if (r.bottom < 0 || r.top > vh) continue;
                const speed = Number(el.dataset.parallax || 0.15);
                el.style.transform = `translate3d(0, ${((r.top + r.height / 2 - vh / 2) * -speed).toFixed(1)}px, 0) scale(1.15)`;
            }
        };
        const onScroll = () => {
            if (!ticking) {
                ticking = true;
                requestAnimationFrame(update);
            }
        };
        window.addEventListener('scroll', onScroll, { passive: true });
        window.addEventListener('resize', onScroll, { passive: true });
        update();
    }

    root.querySelectorAll('[data-occasion-preview]').forEach((box) => {
        const [front, back] = box.querySelectorAll('[data-preview-img]');
        const caption = box.querySelector('[data-preview-caption]');
        if (!front || !back) return;
        let showing = front;
        const swap = (src, text) => {
            if (!src || showing.getAttribute('src') === src) return;
            const next = showing === front ? back : front;
            next.src = src;
            next.classList.remove('opacity-0');
            showing.classList.add('opacity-0');
            showing = next;
            if (caption && text) caption.textContent = text;
        };
        box.querySelectorAll('[data-preview-src]').forEach((item) => {
            const go = () => swap(item.dataset.previewSrc, item.dataset.previewCaption);
            item.addEventListener('mouseenter', go);
            item.addEventListener('focus', go);
        });
    });
}
