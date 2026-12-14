/**
 * Number steppers (Phase 10.A): [data-stepper] with an <input name=… data-min data-max> (kept for the form), a −
 * and a + button and a [data-stepper-label]. The buttons disable at the ends.
 */
export function initSteppers(root = document) {
    root.querySelectorAll('[data-stepper]').forEach((box) => {
        if (box.dataset.bound) return;
        box.dataset.bound = '1';
        const input = box.querySelector('input');
        const label = box.querySelector('[data-stepper-label]');
        const minus = box.querySelector('[data-step="-1"]');
        const plus = box.querySelector('[data-step="1"]');
        const min = Number(input.dataset.min ?? 1);
        const max = Number(input.dataset.max ?? 99);
        const unit = box.dataset.unit ?? '';
        const paint = () => {
            const value = Number(input.value);
            label.textContent = `${value}${unit ? ` ${value === 1 ? unit : `${unit}s`}` : ''}`;
            minus.disabled = value <= min;
            plus.disabled = value >= max;
        };
        for (const btn of [minus, plus]) {
            btn.addEventListener('click', () => {
                const value = Math.min(max, Math.max(min, Number(input.value) + Number(btn.dataset.step)));
                input.value = String(value);
                input.dispatchEvent(new Event('change', { bubbles: true }));
                paint();
            });
        }
        paint();
    });
}
