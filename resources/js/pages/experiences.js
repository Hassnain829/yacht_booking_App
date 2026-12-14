import { revealAll } from '../ui/reveal.js';

/**
 * Experiences page (10.A): instant category filter over the server-rendered chapters, with the URL kept in sync
 * (?category=…; the plain chip links do the same without JS), and the chapter being read:
 *  - the chapter nearest the middle of the screen is `.is-active` (its number fills in brass; on lg+ the others dim);
 *  - on lg+ the sticky photo (data-exp-stage) crossfades to it, with its number, name and price, and the rail
 *    on the photo marks it (a rail mark jumps to its chapter).
 */
export default function experiences() {
    const filter = document.getElementById('exp-filter');
    const list = document.getElementById('exp-list');
    if (!filter || !list) return;

    const rows = Array.from(list.querySelectorAll('article[data-cat]'));
    const empty = document.getElementById('exp-empty');
    const stage = document.querySelector('[data-exp-stage]');
    const pad = (n) => String(n).padStart(2, '0');
    const visible = () => rows.filter((row) => !row.hidden);
    let active = rows.find((row) => row.classList.contains('is-active')) ?? null;

    const activate = (row) => {
        if (!row || row === active) return;
        active = row;
        for (const r of rows) r.classList.toggle('is-active', r === row);
        if (!stage) return;
        for (const img of stage.querySelectorAll('[data-stage-img]')) img.classList.toggle('is-on', img.dataset.for === row.id);
        for (const dot of stage.querySelectorAll('[data-stage-dot]')) dot.classList.toggle('is-on', dot.dataset.for === row.id);
        stage.querySelector('[data-stage-num]').textContent = pad(visible().indexOf(row) + 1);
        stage.querySelector('[data-stage-name]').textContent = row.dataset.name;
        stage.querySelector('[data-stage-meta]').textContent = row.dataset.meta;
    };

    // The last visible chapter whose top has passed the middle of the screen (the first one before that).
    let ticking = false;
    const track = () => {
        ticking = false;
        const shown = visible();
        const middle = window.innerHeight * 0.5;
        activate(shown.filter((row) => row.getBoundingClientRect().top < middle).pop() ?? shown[0]);
    };
    window.addEventListener('scroll', () => {
        if (!ticking) {
            ticking = true;
            requestAnimationFrame(track);
        }
    }, { passive: true });
    window.addEventListener('resize', track);

    const apply = (category) => {
        let shown = 0;
        for (const row of rows) {
            row.hidden = !(category === 'all' || row.dataset.cat === category);
            if (!row.hidden) row.querySelector('[data-num]').textContent = pad(++shown);
        }
        empty?.classList.toggle('hidden', shown > 0);
        if (stage) {
            for (const dot of stage.querySelectorAll('[data-stage-dot]')) dot.hidden = document.getElementById(dot.dataset.for)?.hidden ?? true;
            stage.querySelector('[data-stage-total]').textContent = pad(shown);
        }
        for (const link of filter.querySelectorAll('[data-cat]')) {
            const on = link.dataset.cat === category;
            link.className = on ? filter.dataset.chipOn : filter.dataset.chipOff;
            if (on) link.setAttribute('aria-current', 'true');
            else link.removeAttribute('aria-current');
        }
        history.replaceState(null, '', category === 'all' ? window.location.pathname : `?category=${encodeURIComponent(category)}`);
        active = null;
        track();
        revealAll(list);
    };

    filter.addEventListener('click', (event) => {
        const link = event.target instanceof Element ? event.target.closest('[data-cat]') : null;
        if (!link) return;
        event.preventDefault();
        apply(link.dataset.cat);
    });

    list.classList.add('exp-live');
    track();
}
