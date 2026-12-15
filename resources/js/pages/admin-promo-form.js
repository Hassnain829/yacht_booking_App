/**
 * Admin → Promo codes → add / edit (10.B.4): the "Website promo bar" card. The message box shows only when the code
 * is to be in the bar; the preview follows the message and the code as they are typed; the counter says how many
 * characters are left (90). Display only: the server checks everything.
 */
const MAX = 90;

export default function adminPromoForm() {
    const toggle = document.querySelector('[data-bar-toggle]');
    const fields = document.querySelector('[data-bar-fields]');
    const text = document.querySelector('[data-bar-text]');
    const count = document.querySelector('[data-bar-count]');
    const previewText = document.querySelector('[data-bar-preview-text]');
    const previewCode = document.querySelector('[data-bar-preview-code]');
    const code = document.querySelector('input[name="code"]');
    if (!(toggle instanceof HTMLInputElement) || !fields) return;

    const paint = () => {
        fields.hidden = !toggle.checked;
        const message = text instanceof HTMLInputElement ? text.value.trim() : '';
        if (previewText) previewText.textContent = message || 'Your message';
        if (previewCode) previewCode.textContent = (code instanceof HTMLInputElement && code.value.trim().toUpperCase()) || 'CODE';
        if (count && text instanceof HTMLInputElement) {
            const left = MAX - text.value.length;
            count.textContent = `${left} ${left === 1 ? 'character' : 'characters'} left`;
        }
    };
    toggle.addEventListener('change', paint);
    text?.addEventListener('input', paint);
    code?.addEventListener('input', paint);
    paint();
}
