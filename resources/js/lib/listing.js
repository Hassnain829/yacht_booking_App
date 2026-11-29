/**
 * Small helpers for an owner's listing in the browser (the wizard, PLAN 6.2). The listing itself lives on the
 * server; values from it are always rendered with textContent / html``.
 */
const isObject = (value) => value !== null && typeof value === 'object' && !Array.isArray(value);

/** "Title" or "2021 Cobalt R30" or "Untitled boat" (mockup CYB.listings.title). */
export function listingTitle(listing) {
    const specs = isObject(listing?.specs) ? listing.specs : {};
    const model = [specs.year, specs.make !== 'Other' ? specs.make : '', specs.model].filter((v) => typeof v === 'string' && v.trim()).join(' ');
    return (typeof listing?.title === 'string' && listing.title.trim()) || model || 'Untitled boat';
}
