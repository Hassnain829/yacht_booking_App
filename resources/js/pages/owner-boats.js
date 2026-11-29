/**
 * My boats (real since 6.1): deleting a draft asks first. The listings themselves come from the server.
 */
export default function ownerBoats() {
    for (const form of document.querySelectorAll('form[data-delete-draft]')) {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(`Delete the draft "${form.dataset.deleteDraft}"? This can't be undone.`)) event.preventDefault();
        });
    }
}
