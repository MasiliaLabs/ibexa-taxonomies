import { slugify } from './slug.js';

/**
 * The form of a taxonomy entry (marked `data-masilia-entry` by the bundle, with the names of its name field and of its marker field, which holds the identifier): the identifier follows
 * the name, on a new entry and on an existing one, until the editor types in it. Changing the identifier of an existing entry changes its address.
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

        // Typed by the editor (a trusted event; ours are not): from then on the identifier is theirs. On an existing entry it follows the name too
        // until then (renaming an entry renames its address).
        let typed = false;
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
