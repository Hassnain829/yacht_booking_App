/**
 * Admin → Website → Search & sharing (10.D): each page's "In Google" preview follows its title and description as
 * they are typed — the business name added as the site adds it (first on the home page, last elsewhere), {business}
 * filled in. Display only (textContent): the server checks and saves everything.
 */
export default function adminSeo() {
    const form = document.querySelector('[data-seo-form]');
    if (!(form instanceof HTMLFormElement)) return;
    const business = form.dataset.business || '';
    const separator = form.dataset.separator || ' — ';
    const fill = (text) => text.replaceAll('{business}', business).replace(/\s+/g, ' ').trim();

    form.querySelectorAll('[data-seo-card]').forEach((card) => {
        const title = card.querySelector('[data-seo-title]');
        const description = card.querySelector('[data-seo-description]');
        const previewTitle = card.querySelector('[data-seo-preview-title]');
        const previewDescription = card.querySelector('[data-seo-preview-description]');
        const home = card.getAttribute('data-home') === '1';

        const paint = () => {
            if (previewTitle && title instanceof HTMLInputElement) {
                const words = fill(title.value);
                previewTitle.textContent = words === '' ? business : (home ? business + separator + words : words + separator + business);
            }
            if (previewDescription && description instanceof HTMLTextAreaElement) {
                previewDescription.textContent = fill(description.value);
            }
        };
        title?.addEventListener('input', paint);
        description?.addEventListener('input', paint);
        paint();
    });
}
