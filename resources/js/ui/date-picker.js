/**
 * Date picker (Phase 10.A): an <input type="date" data-date-picker min="YYYY-MM-DD"> becomes a button ("Add a date"
 * / "Sat, Jun 14") + a month calendar in the site's style. The input keeps the YYYY-MM-DD value (it becomes hidden),
 * so the form submits exactly as before. Days before `min` (or after `max`) can't be picked. Arrow keys move by a
 * day / week. Picking or clearing ("Any date") fires `change` on the input, like the native control.
 */
const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const parse = (value) => {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
    return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : null;
};
const WEEK = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];

/**
 * The popover lives on <body> with fixed positioning, so no section's overflow (the hero clips its video) or
 * backdrop blur can cut it. It opens below the field, or above when the screen has no room below.
 */
function place(pop, anchor) {
    pop.style.maxHeight = '';
    const a = anchor.getBoundingClientRect();
    const below = window.innerHeight - a.bottom - 24;
    const above = a.top - 24;
    const natural = pop.scrollHeight;
    const down = below >= natural || below >= above;
    const room = Math.max(160, down ? below : above);
    if (natural > room) pop.style.maxHeight = `${Math.floor(room)}px`;
    const h = pop.getBoundingClientRect().height; // what is really drawn (CSS max-heights included)
    const top = down ? a.bottom + 12 : a.top - h - 12;
    const left = Math.max(12, Math.min(a.left, window.innerWidth - pop.offsetWidth - 12));
    pop.style.top = `${Math.round(top)}px`;
    pop.style.left = `${Math.round(left)}px`;
}

export function initDatePickers(root = document) {
    root.querySelectorAll('input[data-date-picker]').forEach((input) => {
        if (input.dataset.bound) return;
        input.dataset.bound = '1';
        const min = parse(input.min) ?? new Date(new Date().setHours(0, 0, 0, 0));
        const max = parse(input.max);
        const placeholder = input.dataset.placeholder || 'Add a date';
        const name = input.getAttribute('aria-label') || input.labels?.[0]?.textContent.trim(); // before it turns hidden

        const wrap = document.createElement('div');
        wrap.className = 'relative w-full';
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);
        input.type = 'hidden';

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'flex w-full items-center justify-between gap-2 text-left text-sm font-semibold text-navy-950 focus:outline-hidden';
        button.setAttribute('aria-haspopup', 'dialog');
        button.setAttribute('aria-expanded', 'false');
        const label = document.createElement('span');
        label.className = 'truncate';
        if (name) {
            const hint = document.createElement('span');
            hint.className = 'sr-only';
            hint.textContent = `${name}: `;
            button.appendChild(hint);
        }
        button.appendChild(label);
        wrap.appendChild(button);

        const pop = document.createElement('div');
        pop.hidden = true;
        pop.setAttribute('role', 'dialog');
        pop.setAttribute('aria-label', 'Choose a date');
        pop.className = 'menu-pop no-scrollbar fixed z-[70] w-[18.5rem] overflow-y-auto rounded-2xl bg-white p-4 text-left text-navy-900 shadow-2xl ring-1 ring-navy-950/10';
        document.body.appendChild(pop);

        let view = new Date((parse(input.value) ?? min).getFullYear(), (parse(input.value) ?? min).getMonth(), 1);
        let focus = parse(input.value) ?? min;

        const paintLabel = () => {
            const d = parse(input.value);
            label.textContent = d ? d.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' }) : placeholder;
            label.classList.toggle('text-navy-400', !d);
        };
        const render = () => {
            pop.replaceChildren();
            const head = document.createElement('div');
            head.className = 'flex items-center justify-between';
            const prev = document.createElement('button');
            const next = document.createElement('button');
            const title = document.createElement('p');
            title.className = 'font-display text-lg text-navy-950';
            title.textContent = view.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
            for (const [btn, text, delta, name] of [[prev, '‹', -1, 'Previous month'], [next, '›', 1, 'Next month']]) {
                btn.type = 'button';
                btn.textContent = text;
                btn.setAttribute('aria-label', name);
                btn.className = 'grid h-9 w-9 place-items-center rounded-full text-xl text-navy-700 transition hover:bg-navy-50 disabled:opacity-30';
                btn.addEventListener('click', () => {
                    view = new Date(view.getFullYear(), view.getMonth() + delta, 1);
                    render();
                });
            }
            prev.disabled = view <= new Date(min.getFullYear(), min.getMonth(), 1);
            next.disabled = max !== null && view >= new Date(max.getFullYear(), max.getMonth(), 1);
            head.append(prev, title, next);

            const grid = document.createElement('div');
            grid.className = 'mt-3 grid grid-cols-7 gap-1 text-center';
            grid.setAttribute('role', 'grid');
            for (const day of WEEK) {
                const h = document.createElement('span');
                h.className = 'pb-1 text-[11px] font-bold uppercase tracking-wider text-navy-400';
                h.textContent = day;
                grid.appendChild(h);
            }
            for (let i = 0; i < view.getDay(); i++) grid.appendChild(document.createElement('span'));
            const days = new Date(view.getFullYear(), view.getMonth() + 1, 0).getDate();
            const selected = input.value;
            const today = iso(new Date());
            for (let d = 1; d <= days; d++) {
                const date = new Date(view.getFullYear(), view.getMonth(), d);
                const cell = document.createElement('button');
                cell.type = 'button';
                cell.textContent = String(d);
                cell.dataset.date = iso(date);
                cell.disabled = date < min || (max !== null && date > max);
                const isSelected = iso(date) === selected;
                cell.className = [
                    'h-9 rounded-full text-sm font-semibold transition',
                    isSelected ? 'bg-navy-950 text-white' : 'text-navy-800 hover:bg-brass-100',
                    iso(date) === today && !isSelected ? 'ring-1 ring-brass-400' : '',
                    'disabled:cursor-not-allowed disabled:text-navy-200 disabled:hover:bg-transparent',
                ].join(' ');
                cell.setAttribute('aria-label', date.toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }));
                if (isSelected) cell.setAttribute('aria-pressed', 'true');
                cell.tabIndex = iso(date) === iso(focus) ? 0 : -1;
                cell.addEventListener('click', () => pick(date));
                grid.appendChild(cell);
            }
            const foot = document.createElement('div');
            foot.className = 'mt-3 flex items-center justify-between border-t border-navy-100 pt-3 text-xs font-bold';
            const clear = document.createElement('button');
            clear.type = 'button';
            clear.textContent = 'Any date';
            clear.className = 'text-navy-500 hover:text-navy-950';
            clear.addEventListener('click', () => {
                const had = input.value !== '';
                input.value = '';
                if (had) input.dispatchEvent(new Event('change', { bubbles: true }));
                paintLabel();
                close();
            });
            const todayBtn = document.createElement('button');
            todayBtn.type = 'button';
            todayBtn.textContent = 'Today';
            todayBtn.className = 'rounded-full bg-brass-100 px-3 py-1.5 text-brass-800 hover:bg-brass-200';
            todayBtn.addEventListener('click', () => pick(min));
            foot.append(clear, todayBtn);
            pop.append(head, grid, foot);
        };
        const pick = (date) => {
            input.value = iso(date);
            input.dispatchEvent(new Event('change', { bubbles: true }));
            paintLabel();
            close();
        };
        const open = () => {
            if (!pop.hidden) return;
            render();
            pop.hidden = false;
            place(pop, wrap.closest('[data-field]') ?? wrap);
            button.setAttribute('aria-expanded', 'true');
            pop.querySelector('button[tabindex="0"]')?.focus({ preventScroll: true });
            document.addEventListener('pointerdown', outside, true);
            window.addEventListener('scroll', reposition, true);
            window.addEventListener('resize', reposition);
        };
        const close = (focusButton = true) => {
            if (pop.hidden) return;
            pop.hidden = true;
            button.setAttribute('aria-expanded', 'false');
            document.removeEventListener('pointerdown', outside, true);
            window.removeEventListener('scroll', reposition, true);
            window.removeEventListener('resize', reposition);
            if (focusButton) button.focus({ preventScroll: true });
        };
        const reposition = () => place(pop, wrap.closest('[data-field]') ?? wrap);
        const outside = (event) => {
            if (!wrap.contains(event.target) && !pop.contains(event.target)) close(false);
        };
        button.addEventListener('click', () => (pop.hidden ? open() : close()));
        pop.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                close();
                return;
            }
            const moves = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
            const current = document.activeElement?.dataset?.date;
            if (!(event.key in moves) || !current) return;
            event.preventDefault();
            const target = parse(current);
            target.setDate(target.getDate() + moves[event.key]);
            if (target < min || (max !== null && target > max)) return;
            focus = target;
            view = new Date(target.getFullYear(), target.getMonth(), 1);
            render();
            pop.querySelector(`button[data-date="${iso(target)}"]`)?.focus();
        });
        input.addEventListener('change', paintLabel); // a page script that sets the value repaints the button
        paintLabel();
    });
}
