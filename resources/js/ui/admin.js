import { toast } from '../lib/toast.js';

/**
 * Admin shell: sidebar drawer on small screens, <dialog> modals, and the jump to the first error after a save.
 *   <button data-open-modal="refund-modal"> … <dialog id="refund-modal"> … <button data-close-modal>
 *
 * Since 10.B the admin moves between pages without reloading (Hotwire Turbo, started in app.js; the sidebar stays —
 * `data-turbo-permanent` — and its items are refreshed from each new page). So the work is split:
 *  - initAdmin(): once per browser page life — listeners on `document` (delegated: they keep working for the new
 *    content of every page), the sidebar's place and the loading bar;
 *  - initAdminPage(): for each page shown — reopen a dialog that came back with errors, show the first error, and
 *    watch the record form for unsaved changes.
 */
let started = false;

/** Questions to ask before going to another admin page: each returns true when its page has unsaved changes. */
const leaveGuards = new Set();

/** A page script registers "has unsaved changes?" so a Turbo visit asks first (beforeunload doesn't fire for it). */
export function addLeaveGuard(check) {
    leaveGuards.add(check);
}

export function initAdmin() {
    const sidebar = document.getElementById('admin-sidebar');
    if (!sidebar || started) {
        if (sidebar) initAdminPage();
        return;
    }
    started = true;

    // Drawer (phones / tablets). The menu button is in the top bar, which each page replaces: delegated.
    const setOpen = (open) => {
        const toggle = document.querySelector('[data-admin-menu]');
        sidebar.classList.toggle('is-open', open);
        document.querySelector('[data-admin-overlay]')?.classList.toggle('hidden', !open);
        toggle?.setAttribute('aria-expanded', String(open));
        document.documentElement.classList.toggle('overflow-hidden', open);
        if (open) setTimeout(() => sidebar.querySelector('a')?.focus(), 60);
    };
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && sidebar.classList.contains('is-open')) {
            setOpen(false);
            document.querySelector('[data-admin-menu]')?.focus();
        }
    });

    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (target?.closest('[data-admin-menu]')) {
            setOpen(!sidebar.classList.contains('is-open'));
            return;
        }
        if (target?.closest('[data-admin-overlay]')) {
            setOpen(false);
            return;
        }
        const opener = target?.closest('[data-open-modal]');
        if (opener) {
            const dialog = document.getElementById(opener.dataset.openModal);
            if (dialog instanceof HTMLDialogElement) {
                dialog.showModal();
                dialog.querySelector('input:not([type=hidden]), select, textarea')?.focus();
            }
            return;
        }
        if (target?.closest('[data-close-modal]')) target.closest('dialog')?.close();
        if (target instanceof HTMLDialogElement) target.close(); // click on the backdrop
    });

    openRowsOnClick();

    // A demo form inside a modal closes the modal once it is valid (ui/demo-forms.js shows the toast).
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (form instanceof HTMLFormElement && form.hasAttribute('data-demo-form') && form.closest('dialog') && form.checkValidity()) {
            setTimeout(() => form.closest('dialog')?.close(), 0);
        }
    });

    // Turbo (10.B): ask before leaving unsaved changes; refresh the kept sidebar from the new page; close the drawer.
    document.addEventListener('turbo:before-visit', (event) => {
        const unsaved = [...leaveGuards].some((check) => check());
        if (unsaved && !window.confirm('Leave this page? Changes you made may not be saved.')) event.preventDefault();
    });
    document.addEventListener('turbo:visit', () => setOpen(false));
    // Turbo moves the kept sidebar into the new page, and moving an element resets its scroll: note it, put it back.
    let navTop = 0;
    document.addEventListener('turbo:before-render', (event) => {
        leaveGuards.clear();
        navTop = sidebar.querySelector('[data-admin-nav]')?.scrollTop ?? 0;
        refreshSidebar(sidebar, event.detail?.newBody);
    });
    document.addEventListener('turbo:render', () => {
        const nav = sidebar.querySelector('[data-admin-nav]');
        if (!(nav instanceof HTMLElement)) return;
        nav.scrollTop = navTop;
        bringCurrentIntoView(nav);
        sessionStorage.setItem(NAV_SCROLL_KEY, String(Math.round(nav.scrollTop)));
    });

    keepSidebarPlace(sidebar);
    showLoadingBar();
    initAdminPage();
    // The record form's right-hand column (x-admin.form-aside) fits the screen through ui/sticky-panels.js.
}

/**
 * Whole rows open their record (10.B.3, the user: "list pr kahin bhi click kare tou open hojae"): a list row with
 * `data-href` opens it on a click anywhere in the row — the row's own link stays for the keyboard and screen readers.
 * A click on something that does its own thing (a link, a button, a switch, a box, a field) keeps doing that; while
 * text is being selected nothing opens; Ctrl / Cmd / middle click opens a new tab, like a link.
 */
function openRowsOnClick() {
    const interactive = 'a, button, input, select, textarea, label, summary, details, [role="switch"], [role="button"], [data-no-row-link]';
    const target = (event) => {
        const el = event.target instanceof Element ? event.target : null;
        const row = el?.closest('tr[data-href]');
        if (!row || el.closest(interactive)) return null;
        if (String(window.getSelection?.() ?? '').trim() !== '') return null; // selecting text, not opening
        const url = new URL(row.dataset.href, window.location.href);
        return url.origin === window.location.origin ? url.href : null; // only this site's pages
    };
    document.addEventListener('click', (event) => {
        if (event.button !== 0 || event.defaultPrevented) return;
        const href = target(event);
        if (!href) return;
        if (event.ctrlKey || event.metaKey || event.shiftKey) {
            window.open(href, '_blank', 'noopener');
        } else if (window.Turbo?.visit) {
            window.Turbo.visit(href);
        } else {
            window.location.assign(href);
        }
    });
    document.addEventListener('auxclick', (event) => {
        if (event.button !== 1) return;
        const href = target(event);
        if (href) window.open(href, '_blank', 'noopener');
    });
}

/** The work for each admin page shown (the first one and every page Turbo brings in). */
export function initAdminPage() {
    // A dialog whose form came back with errors opens again, so the admin sees them (x-admin.modal :open).
    const reopen = document.querySelector('dialog[data-open-on-load]');
    if (reopen instanceof HTMLDialogElement) {
        if (!reopen.open) reopen.showModal();
    } else {
        revealFirstError();
    }
    guardUnsavedChanges();
    showCounters();
}

/**
 * Live counters under fields whose length is limited because of how they show on the website (10.B.5):
 *  - `data-counter` on an input / textarea with `maxlength` → "23 / 40", amber near the limit, red at it;
 *  - `data-counter-soft="160"` → also says when only the first 160 characters show on the site;
 *  - `data-counter-lines="8" data-counter-line-max="40"` (one item per line) → "3 / 8 items", and which line is too long.
 * Display only: the server checks the same limits.
 */
function showCounters() {
    document.querySelectorAll('[data-counter], [data-counter-lines]').forEach((field) => {
        if (!(field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement) || field.dataset.counterBound) return;
        field.dataset.counterBound = '1';
        const max = field.maxLength > 0 ? field.maxLength : 0;
        const soft = Number(field.dataset.counterSoft || 0);
        const lines = Number(field.dataset.counterLines || 0);
        const lineMax = Number(field.dataset.counterLineMax || 0);
        const out = document.createElement('p');
        out.className = 'mt-1 text-right text-[11px] font-semibold';
        out.setAttribute('aria-live', 'polite');
        (field.parentElement?.classList.contains('relative') ? field.parentElement : field).after(out);

        const paint = () => {
            let text;
            let tone;
            if (lines > 0) {
                const items = field.value.split(/\r?\n/).map((line) => line.trim()).filter(Boolean);
                const tooLong = lineMax > 0 ? items.findIndex((line) => line.length > lineMax) : -1;
                if (items.length > lines) [text, tone] = [`${items.length} / ${lines} items — remove ${items.length - lines}`, 'red'];
                else if (tooLong >= 0) [text, tone] = [`Line ${tooLong + 1} is longer than ${lineMax} characters`, 'red'];
                else [text, tone] = [`${items.length} / ${lines} items`, items.length === lines ? 'amber' : 'muted'];
            } else {
                const length = field.value.length;
                text = max > 0 ? `${length} / ${max}` : String(length);
                tone = max > 0 && length >= max ? 'red' : max > 0 && length >= max * 0.9 ? 'amber' : 'muted';
                if (soft > 0 && length > soft) {
                    text += ` — guests see the first ${soft}`;
                    tone = tone === 'red' ? 'red' : 'amber';
                }
            }
            out.textContent = text;
            out.classList.toggle('text-navy-400', tone === 'muted');
            out.classList.toggle('text-amber-700', tone === 'amber');
            out.classList.toggle('text-red-600', tone === 'red');
        };
        field.addEventListener('input', paint);
        paint();
    });
}

/**
 * The sidebar stays on screen between pages (data-turbo-permanent): take each item's fresh state — which one is the
 * page's own, the counts, each group's "waiting" number — from the new page's copy. Same items in the same order (the
 * layout draws them), so only they change; a group the admin opened stays open, and the new page's own group opens
 * (the groups are an accordion: <details name="admin-nav">, one open at a time). Its scroll position is put back after
 * the page is drawn (turbo:render, above); icons are drawn again by renderIcons().
 */
function refreshSidebar(sidebar, newBody) {
    const fresh = newBody?.querySelector?.('#admin-sidebar [data-admin-nav]');
    const nav = sidebar.querySelector('[data-admin-nav]');
    if (!(fresh instanceof HTMLElement) || !(nav instanceof HTMLElement)) return;
    const parts = 'li, [data-nav-sum]';
    const now = [...nav.querySelectorAll(parts)];
    const next = [...fresh.querySelectorAll(parts)];
    if (now.length === next.length) {
        now.forEach((part, i) => {
            if (part.outerHTML !== next[i].outerHTML) part.replaceWith(document.importNode(next[i], true));
        });
    } else {
        nav.innerHTML = fresh.innerHTML;
    }
    const group = nav.querySelector('[aria-current="page"]')?.closest('details');
    if (group instanceof HTMLDetailsElement && !group.open) group.open = true;
}

const NAV_SCROLL_KEY = 'admin-nav-scroll';

/** The page's own item in sight in the sidebar (without moving the page). */
function bringCurrentIntoView(nav) {
    const current = nav.querySelector('[aria-current="page"]');
    if (!(current instanceof HTMLElement)) return;
    const top = current.offsetTop - nav.offsetTop;
    const outOfSight = top < nav.scrollTop || top + current.offsetHeight > nav.scrollTop + nav.clientHeight;
    if (outOfSight) nav.scrollTop = Math.max(0, top - nav.clientHeight / 2 + current.offsetHeight / 2);
}

/**
 * The sidebar stays where the admin left it: between Turbo pages it simply isn't replaced; across a full page load
 * (a reload, a new tab) its scroll position comes back from sessionStorage. The page's own item is brought into view.
 */
function keepSidebarPlace(sidebar) {
    const nav = sidebar.querySelector('[data-admin-nav]');
    if (!(nav instanceof HTMLElement)) return;

    const saved = Number(sessionStorage.getItem(NAV_SCROLL_KEY));
    if (Number.isFinite(saved) && saved > 0) nav.scrollTop = saved;
    bringCurrentIntoView(nav);

    const remember = () => sessionStorage.setItem(NAV_SCROLL_KEY, String(Math.round(nav.scrollTop)));
    nav.addEventListener('scroll', remember, { passive: true });
    window.addEventListener('pagehide', remember);
}

/**
 * A thin brass bar at the top while the next page loads: a Turbo visit or form send, or a plain link / form leaving
 * the admin. The new page brings a fresh, idle bar; if nothing comes (the "unsaved changes" question answered
 * Cancel, a download, a network error) the bar goes after a few seconds or on the error.
 */
function showLoadingBar() {
    let timer = null;
    const bar = () => document.querySelector('[data-admin-progress]');
    const stop = () => bar()?.classList.remove('is-loading');
    const start = () => {
        const el = bar();
        if (!(el instanceof HTMLElement)) return;
        el.classList.remove('is-loading');
        void el.offsetWidth; // restart the animation
        el.classList.add('is-loading');
        clearTimeout(timer);
        timer = setTimeout(stop, 8000);
    };
    window.addEventListener('pageshow', stop);
    document.addEventListener('turbo:visit', start);
    document.addEventListener('turbo:submit-start', start);
    document.addEventListener('turbo:fetch-request-error', stop);
    document.addEventListener('turbo:submit-end', (event) => {
        if (!event.detail?.success) stop();
    });

    // Leaving the admin (the website, the account pages): a normal page load, not Turbo.
    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
        if (!(link instanceof HTMLAnchorElement) || link.target === '_blank' || link.hasAttribute('download')) return;
        const url = new URL(link.href, window.location.href);
        if (url.origin !== window.location.origin || url.pathname.startsWith('/admin')) return; // Turbo shows it
        start();
    });
}

/**
 * A record form (the one with the Save buttons) that has unsaved edits asks before the page goes away.
 * That covers a link, Cancel, another form on the page (a photo button, a block, Publish, Trash) and closing the
 * tab. Saving the form itself never asks. A form that came back with errors starts as unsaved: what is typed
 * there isn't saved yet. Controls that belong to another form (form="…", e.g. a photo's description) don't count.
 * Other forms with typed text join in with `data-guard` (10.B.6).
 */
function guardUnsavedChanges() {
    const forms = new Set();
    const record = document.querySelector('[data-form-actions], [data-form-bar]')?.closest('form');
    if (record instanceof HTMLFormElement) forms.add(record);
    // 10.B.6: smaller forms that hold typed text (a reply, a booking's notes) opt in with data-guard.
    document.querySelectorAll('form[data-guard]').forEach((form) => forms.add(form));
    forms.forEach(guardForm);
}

/** @param {HTMLFormElement} form */
function guardForm(form) {
    // Errors of the form's own fields only: a failed block add shows its errors inside the boat form's area too.
    let unsaved = [...form.querySelectorAll('[data-field-error]')].some((error) => {
        const field = error instanceof HTMLElement ? fieldFor(error) : null;
        return (field instanceof HTMLInputElement || field instanceof HTMLSelectElement || field instanceof HTMLTextAreaElement) && field.form === form;
    });
    const mark = (event) => {
        const field = event.target;
        if ((field instanceof HTMLInputElement || field instanceof HTMLSelectElement || field instanceof HTMLTextAreaElement) && field.form === form) {
            unsaved = true;
        }
    };
    form.addEventListener('input', mark);
    form.addEventListener('change', mark);
    form.addEventListener('submit', (event) => {
        // A preview opens in a new tab (formtarget="_blank", the legal pages): nothing is saved, so this page still asks.
        const target = event.submitter?.getAttribute('formtarget') ?? form.getAttribute('target');
        if (target === '_blank') return;
        unsaved = false;
    });
    addLeaveGuard(() => form.isConnected && unsaved); // another admin page (Turbo) asks too
    window.addEventListener('beforeunload', (event) => {
        if (!unsaved || !form.isConnected) return; // a form from an earlier page (Turbo) is gone
        event.preventDefault(); // the browser asks "Leave site? Changes you made may not be saved."
        event.returnValue = ''; // older Safari / Chrome
    });
}

/**
 * A form that failed validation comes back as a new page scrolled to the top, so the admin can't see what went
 * wrong on a long form. Bring the first error message ([data-field-error], set by the x-form components and the
 * custom field groups) to the middle of the screen, put the cursor in its field and say how many need a fix.
 */
function revealFirstError() {
    const errors = document.querySelectorAll('#main [data-field-error]');
    const first = errors[0];
    if (!(first instanceof HTMLElement)) return;

    first.scrollIntoView({ block: 'center' });
    const field = fieldFor(first);
    if (field) field.focus({ preventScroll: true });

    toast(errors.length > 1 ? `${errors.length} fields need a fix. The first one is highlighted.` : 'Please fix the highlighted field.', 'error', { duration: 5000 });
}

/**
 * The control an error message belongs to: the one that names it in aria-describedby (x-form components), else the
 * first control in the same field group (durations, hours, features, refund rules).
 *
 * @param {HTMLElement} error
 * @returns {HTMLElement|null}
 */
function fieldFor(error) {
    const controls = 'input:not([type=hidden]):not([disabled]), select:not([disabled]), textarea:not([disabled])';
    if (error.id) {
        const described = document.querySelector(`[aria-describedby~="${CSS.escape(error.id)}"]`);
        if (described instanceof HTMLElement) return described;
    }
    let group = error.parentElement;
    for (let depth = 0; group && depth < 3 && !group.matches('form, main'); depth += 1, group = group.parentElement) {
        const control = group.querySelector(controls);
        if (control instanceof HTMLElement) return control;
    }

    return null;
}
