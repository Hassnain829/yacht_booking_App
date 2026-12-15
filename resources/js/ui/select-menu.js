/**
 * Custom dropdowns (Phase 10.A): a <select data-select-menu> becomes a button + listbox in the site's style. The
 * native select stays in the form (hidden) and keeps its value, so the form works the same with or without JS.
 * Keyboard: Enter / Space / ArrowDown open; arrows move; Enter picks; Escape closes; typing a letter jumps.
 */
/**
 * The popover lives on <body> with fixed positioning, so no section's overflow (the hero clips its video) or
 * backdrop blur can cut it. It opens below the field, or above when the screen has no room below.
 */
function place(pop, anchor) {
    pop.style.maxHeight = '';
    if (pop.getAttribute('role') === 'listbox') pop.style.width = `${Math.max(240, Math.round(anchor.getBoundingClientRect().width))}px`;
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

/** Menus made so far: a page that re-renders its form (the listing wizard) calls initSelectMenus() again, and the
 *  lists of selects that are gone are removed from <body> then. */
const menus = new Set();

export function initSelectMenus(root = document) {
    for (const menu of menus) {
        if (!menu.select.isConnected) {
            menu.list.remove();
            menus.delete(menu);
        }
    }
    root.querySelectorAll('select[data-select-menu]').forEach((select) => {
        if (select.dataset.bound || select.disabled) return; // a disabled select stays the native control
        select.dataset.bound = '1';

        const wrap = document.createElement('div');
        wrap.className = 'relative w-full';
        select.parentNode.insertBefore(wrap, select);
        wrap.appendChild(select);
        select.classList.add('sr-only');
        select.tabIndex = -1;
        select.setAttribute('aria-hidden', 'true');

        const listId = `${select.name || 'select'}-menu-${Math.random().toString(36).slice(2, 7)}`;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'flex w-full items-center justify-between gap-2 text-left text-sm font-semibold text-navy-950 focus:outline-hidden';
        button.setAttribute('aria-haspopup', 'listbox');
        button.setAttribute('aria-expanded', 'false');
        button.setAttribute('aria-controls', listId);
        const label = document.createElement('span');
        label.className = 'truncate';
        // The native select is hidden from screen readers now: the button says what it is for ("Guests: 6+ guests").
        const name = select.getAttribute('aria-label') || select.labels?.[0]?.textContent.trim();
        if (name) {
            const hint = document.createElement('span');
            hint.className = 'sr-only';
            hint.textContent = `${name}: `;
            button.appendChild(hint);
        }
        const chevron = document.createElement('span');
        chevron.className = 'select-chevron shrink-0 text-navy-400 transition-transform duration-200';
        chevron.textContent = '▾';
        button.append(label, chevron);
        wrap.appendChild(button);

        const list = document.createElement('ul');
        list.id = listId;
        list.setAttribute('role', 'listbox');
        list.tabIndex = -1;
        list.hidden = true;
        list.className = 'menu-pop no-scrollbar fixed z-[70] max-h-80 overflow-y-auto rounded-2xl bg-white p-2 text-left shadow-2xl ring-1 ring-navy-950/10';
        document.body.appendChild(list);
        menus.add({ select, list });

        const options = Array.from(select.options);
        let active = Math.max(0, select.selectedIndex);
        const items = options.map((option, index) => {
            const li = document.createElement('li');
            li.setAttribute('role', 'option');
            li.id = `${listId}-${index}`;
            li.className = 'flex cursor-pointer items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-navy-800 transition-colors';
            li.textContent = option.textContent;
            const tick = document.createElement('span');
            tick.className = 'select-tick text-brass-500';
            tick.textContent = '✓';
            li.appendChild(tick);
            li.addEventListener('mousedown', (event) => event.preventDefault());
            li.addEventListener('click', () => choose(index));
            li.addEventListener('mousemove', () => highlight(index));
            list.appendChild(li);
            return li;
        });

        const paint = () => {
            label.textContent = select.options[select.selectedIndex]?.textContent ?? '';
            items.forEach((li, index) => {
                const selected = index === select.selectedIndex;
                li.setAttribute('aria-selected', String(selected));
                li.querySelector('.select-tick').style.visibility = selected ? 'visible' : 'hidden';
            });
        };
        const highlight = (index) => {
            active = Math.max(0, Math.min(items.length - 1, index));
            items.forEach((li, i) => li.classList.toggle('bg-navy-50', i === active));
            list.setAttribute('aria-activedescendant', items[active].id);
            items[active].scrollIntoView({ block: 'nearest' });
        };
        const open = () => {
            if (!list.hidden) return;
            list.hidden = false;
            place(list, wrap.closest('[data-field]') ?? wrap);
            button.setAttribute('aria-expanded', 'true');
            chevron.classList.add('rotate-180');
            highlight(select.selectedIndex);
            list.focus({ preventScroll: true });
            document.addEventListener('pointerdown', outside, true);
            window.addEventListener('scroll', reposition, true);
            window.addEventListener('resize', reposition);
        };
        const close = (focusButton = true) => {
            if (list.hidden) return;
            list.hidden = true;
            button.setAttribute('aria-expanded', 'false');
            chevron.classList.remove('rotate-180');
            document.removeEventListener('pointerdown', outside, true);
            window.removeEventListener('scroll', reposition, true);
            window.removeEventListener('resize', reposition);
            if (focusButton) button.focus({ preventScroll: true });
        };
        const reposition = () => place(list, wrap.closest('[data-field]') ?? wrap);
        const outside = (event) => {
            if (!wrap.contains(event.target) && !list.contains(event.target)) close(false);
        };
        const choose = (index) => {
            select.selectedIndex = index;
            select.dispatchEvent(new Event('change', { bubbles: true }));
            paint();
            close();
        };

        button.addEventListener('click', () => (list.hidden ? open() : close()));
        button.addEventListener('keydown', (event) => {
            if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(event.key)) {
                event.preventDefault();
                open();
            }
        });
        list.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowDown') highlight(active + 1);
            else if (event.key === 'ArrowUp') highlight(active - 1);
            else if (event.key === 'Home') highlight(0);
            else if (event.key === 'End') highlight(items.length - 1);
            else if (event.key === 'Enter' || event.key === ' ') choose(active);
            else if (event.key === 'Escape' || event.key === 'Tab') close(event.key === 'Escape');
            else if (event.key.length === 1) {
                const next = options.findIndex((o, i) => i > active && o.textContent.trim().toLowerCase().startsWith(event.key.toLowerCase()));
                const first = options.findIndex((o) => o.textContent.trim().toLowerCase().startsWith(event.key.toLowerCase()));
                if (next >= 0 || first >= 0) highlight(next >= 0 ? next : first);
            } else return;
            event.preventDefault();
        });
        select.addEventListener('change', paint);
        // A <label> around the field (or a page script) focusing the hidden select hands the focus to the button.
        select.addEventListener('focus', () => button.focus({ preventScroll: true }));
        paint();
    });
}
