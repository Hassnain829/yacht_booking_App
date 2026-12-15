/**
 * Entry point for every page.
 *
 * Shared behaviour (header, menu, reveal, accordions, carousels, counters, lightbox, newsletter)
 * runs on every page. Page-specific code lives in resources/js/pages/<name>.js and is loaded only
 * on the page whose <body data-page="<name>">; Vite gives each page its own chunk. Only files that
 * exist in pages/ can be loaded, so data-page can't load arbitrary code.
 *
 * <html class="js"> is rendered by the server (layouts/app.blade.php), so no inline script is needed.
 */
import { renderIcons } from './lib/icons.js';
import { initHeader } from './ui/header.js';
import { initMobileMenu } from './ui/mobile-menu.js';
import { revealAll } from './ui/reveal.js';
import { initAccordions } from './ui/accordion.js';
import { initCarousels } from './ui/carousel.js';
import { initCounters } from './ui/counters.js';
import { initLightboxes } from './ui/lightbox.js';
import { initNewsletter } from './ui/newsletter.js';
import { initTabs } from './ui/tabs.js';
import { initQuickBook } from './ui/quick-book.js';
import { initSoon } from './ui/soon.js';
import { initOwnerNav } from './ui/owner-nav.js';
import { initPasswordToggles } from './ui/password-toggle.js';
import { initDemoForms } from './ui/demo-forms.js';
import { initAdmin, initAdminPage } from './ui/admin.js';
import { initAccountMenu } from './ui/account-menu.js';
import { initStickyPanels } from './ui/sticky-panels.js';
import { initSelectMenus } from './ui/select-menu.js';
import { initDatePickers } from './ui/date-picker.js';
import { initSteppers } from './ui/stepper.js';
import { initMotion } from './ui/motion.js';

renderIcons();
initHeader();
initMobileMenu();
initAccordions();
initCarousels();
initCounters();
initLightboxes();
initNewsletter();
initTabs();
initQuickBook();
initSoon();
initOwnerNav();
initPasswordToggles();
initDemoForms();
initAdmin();
initAccountMenu();
initStickyPanels();
initSelectMenus();
initDatePickers();
initSteppers();
initMotion();
revealAll();

const pages = import.meta.glob('./pages/*.js');

/** The page's own script (body data-page), if there is one. */
function runPageScript() {
    const page = document.body.dataset.page;
    const loader = page ? pages[`./pages/${page}.js`] : undefined;
    if (loader) {
        loader()
            .then((module) => module.default?.())
            .catch((error) => console.error(`Page script "${page}" failed`, error));
    }
}

runPageScript();

/*
 * Admin only (10.B, the user's request): moving between admin pages without reloading — Hotwire Turbo, loaded only
 * here (its own chunk, never on the public site). <meta name="turbo-root" content="/admin"> keeps it to admin
 * addresses; the website and the account pages load normally. The sidebar stays (data-turbo-permanent). After each
 * page Turbo brings in, the page's parts are set up again: only the steps that bind to the new content (each skips
 * what it has seen); listeners on `document` are set once above. Turbo's own progress bar is off (it adds a <style>
 * the CSP would refuse after a page change): ui/admin.js shows ours.
 */
if (document.getElementById('admin-sidebar')) {
    import('@hotwired/turbo')
        .then(({ session }) => {
            session.progressBarDelay = 2147483647; // never (the largest timer delay)
            let rendered = false;
            document.addEventListener('turbo:render', () => {
                rendered = true;
            });
            document.addEventListener('turbo:load', () => {
                if (!rendered) return; // the first page: already set up above
                rendered = false;
                renderIcons();
                initAccordions();
                initTabs();
                initSelectMenus();
                initDatePickers();
                initStickyPanels();
                initAdminPage();
                revealAll();
                runPageScript();
            });
        })
        .catch((error) => console.error('Turbo failed to load; admin pages load normally', error));
}
