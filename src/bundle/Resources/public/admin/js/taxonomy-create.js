/**
 * "Add an entry" in the content edit form: under a taxonomy field, a button opens a line for the name of a new entry; it is created
 * through the admin API (masilia_taxonomy/manage, the CSRF token of the page), added to the field's dropdown and chosen. The field
 * carries what is needed in data-masilia-* attributes (see masilia_taxonomy.html.twig); without them (no permission) nothing shows.
 */
(() => {
    const trans = (id, fallback) => {
        const text = window.Translator ? window.Translator.trans(id, {}, 'masilia_ibexa_taxonomies') : id;

        return text && text !== id ? text : fallback;
    };

    const slugify = (name) => name.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 100);
    const csrf = () => document.querySelector('meta[name="CSRF-Token"]')?.content ?? '';
    const siteaccess = () => document.querySelector('meta[name="SiteAccess"]')?.content ?? '';

    const setup = (select) => {
        const field = select.closest('.ibexa-field-edit');
        if (field === null || field.dataset.masiliaCreate === 'ready') {
            return;
        }
        field.dataset.masiliaCreate = 'ready';

        const box = document.createElement('div');
        box.className = 'masilia-taxonomy-create';
        box.innerHTML = '<button type="button" class="ibexa-btn ibexa-btn--secondary ibexa-btn--small masilia-taxonomy-create__open"></button>'
            + '<span class="masilia-taxonomy-create__form" hidden>'
            + '<input type="text" class="ibexa-input ibexa-input--text ibexa-input--small masilia-taxonomy-create__name">'
            + '<button type="button" class="ibexa-btn ibexa-btn--primary ibexa-btn--small masilia-taxonomy-create__save"></button>'
            + '<button type="button" class="ibexa-btn ibexa-btn--ghost ibexa-btn--small masilia-taxonomy-create__cancel"></button>'
            + '</span><p class="masilia-taxonomy-create__error ibexa-form-error" role="alert" hidden></p>';
        const open = box.querySelector('.masilia-taxonomy-create__open');
        const form = box.querySelector('.masilia-taxonomy-create__form');
        const name = box.querySelector('.masilia-taxonomy-create__name');
        const save = box.querySelector('.masilia-taxonomy-create__save');
        const cancel = box.querySelector('.masilia-taxonomy-create__cancel');
        const error = box.querySelector('.masilia-taxonomy-create__error');
        open.textContent = trans('edit_form.add', 'Add an entry');
        save.textContent = trans('edit_form.create', 'Create and choose');
        cancel.textContent = trans('edit_form.cancel', 'Cancel');
        name.placeholder = trans('edit_form.name', 'Name of the new entry');
        (field.querySelector('.ibexa-field-edit__data') ?? field).appendChild(box);

        const toggle = (shown) => {
            form.hidden = !shown;
            open.hidden = shown;
            error.hidden = true;
            if (shown) {
                name.focus();
            } else {
                name.value = '';
            }
        };
        open.addEventListener('click', () => toggle(true));
        cancel.addEventListener('click', () => toggle(false));
        // Enter creates the entry: it must not submit the whole content form.
        name.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                save.click();
            }
        });

        save.addEventListener('click', async () => {
            const text = name.value.trim();
            if (text === '') {
                return;
            }
            const language = select.dataset.masiliaLanguage || document.documentElement.lang || 'eng-GB';
            const root = Number(select.dataset.masiliaRoot ?? 0);
            save.disabled = true;
            error.hidden = true;
            try {
                const response = await fetch(select.dataset.masiliaCreateUrl, {
                    method: 'POST',
                    mode: 'same-origin',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrf(), 'X-Siteaccess': siteaccess() },
                    body: JSON.stringify({ identifier: slugify(text), names: { [language]: text }, mainLanguage: language, parentId: root > 0 ? root : null }),
                });
                const body = await response.json().catch(() => ({}));
                if (!response.ok) {
                    throw new Error(body.error?.message ?? trans('edit_form.failed', 'The entry could not be created.'));
                }

                // The new entry joins the options, and Ibexa's dropdown is told to read them again, then chooses it.
                const option = document.createElement('option');
                option.value = String(body.id);
                option.textContent = text;
                select.appendChild(option);
                const dropdown = field.querySelector('.ibexa-dropdown')?.ibexaInstance;
                if (dropdown) {
                    dropdown.recreateOptions();
                    dropdown.selectOption(String(body.id), true);
                } else {
                    option.selected = true;
                }
                toggle(false);
            } catch (failure) {
                error.textContent = failure.message;
                error.hidden = false;
            } finally {
                save.disabled = false;
            }
        });
    };

    const scan = () => document.querySelectorAll('select[data-masilia-create-url]').forEach(setup);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', scan);
    } else {
        scan();
    }
})();
