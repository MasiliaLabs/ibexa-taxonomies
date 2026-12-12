import { slugify } from './slug.js';

/**
 * The form of a taxonomy entry (marked `data-masilia-entry` by the bundle, with the names of its name field and of its marker field, which holds the identifier): the identifier is filled from
 * the name while the editor has not typed one; an identifier that is already set (an existing entry) is left alone, because changing it
 * changes the address of the entry.
 */
(() => {
    const setup = (form) => {
        if (form.dataset.masiliaIdentifier === 'ready') {
            return;
        }
        form.dataset.masiliaIdentifier = 'ready';

        let mapping;
        try {
            mapping = JSON.parse(form.dataset.masiliaEntry);
        } catch {
            return;
        }
        const field = (identifier) => form.querySelector(`input[name$="[fieldsData][${identifier}][value]"]`);
        const name = field(mapping.name);
        // The identifier is in the marker field of the type, next to the parent: [value][identifier].
        const identifier = form.querySelector(`input[name$="[fieldsData][${mapping.identifier}][value][identifier]"]`);
        if (name === null || identifier === null) {
            return;
        }

        // Typed by the editor (a trusted event; ours are not): from then on the identifier is theirs.
        let typed = identifier.value !== '';
        identifier.addEventListener('input', (event) => {
            if (event.isTrusted) {
                typed = identifier.value !== '';
            }
        });
        name.addEventListener('input', () => {
            if (typed) {
                return;
            }
            identifier.value = slugify(name.value);
            identifier.dispatchEvent(new Event('input', { bubbles: true }));
        });
    };

    const scan = () => document.querySelectorAll('form[data-masilia-entry]').forEach(setup);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', scan);
    } else {
        scan();
    }
})();
