/**
 * Manage a boat → Add-ons (PLAN 6.5): ask before removing an add-on from the boat's checkout. The server does the rest.
 */
export default function ownerAddons() {
    for (const form of document.querySelectorAll('form[data-confirm]')) {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm)) event.preventDefault();
        });
    }
}
