/**
 * The Content tab of an entry (EntryUsageTab): "Assign content" opens the Universal Discovery Widget to choose contents that get the
 * entry; "Unassign" takes it off the checked ones after a confirmation. Both call the admin API (masilia_taxonomy/assign, the CSRF
 * token of the page) which publishes a new version of each content and answers with what was done and what was left alone and why.
 */
(() => {
    const trans = (id, params, fallback) => {
        const text = window.Translator ? window.Translator.trans(id, params ?? {}, 'masilia_ibexa_taxonomies') : id;

        return text && text !== id ? text : fallback;
    };
    const csrf = () => document.querySelector('meta[name="CSRF-Token"]')?.content ?? '';
    const siteaccess = () => document.querySelector('meta[name="SiteAccess"]')?.content ?? '';

    const post = async (url, contentIds) => {
        const response = await fetch(url, {
            method: 'POST',
            mode: 'same-origin',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrf(), 'X-Siteaccess': siteaccess() },
            body: JSON.stringify({ contentIds }),
        });
        const body = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(body.error?.message ?? trans('usage.failed', {}, 'The change could not be made.'));
        }

        return body;
    };

    const setup = (root) => {
        if (root.dataset.masiliaUsage === 'ready') {
            return;
        }
        root.dataset.masiliaUsage = 'ready';

        const message = root.querySelector('.masilia-taxonomy-usage__message');
        const assign = root.querySelector('.masilia-taxonomy-usage__assign');
        const unassign = root.querySelector('.masilia-taxonomy-usage__unassign');
        const checks = () => [...root.querySelectorAll('.masilia-taxonomy-usage__check')];
        const checked = () => checks().filter((box) => box.checked).map((box) => Number(box.value));

        const show = (text) => {
            message.textContent = text;
            message.hidden = text === '';
        };

        // What the API answered: reload when something changed and nothing is left to say, else say what was left alone.
        const report = (result) => {
            const skipped = Object.entries(result.skipped ?? {});
            const done = (result.done ?? []).length;
            if (skipped.length === 0) {
                window.location.reload();

                return;
            }
            show([
                trans('usage.done', { done }, `${done} contents changed.`),
                trans('usage.skipped', { skipped: skipped.length }, `${skipped.length} contents left alone:`),
                ...skipped.map(([id, reason]) => `#${id}: ${reason}`),
            ].join('\n'));
            message.style.whiteSpace = 'pre-line';
            if (done > 0) {
                root.dataset.masiliaStale = 'true';
            }
        };

        const run = async (url, ids) => {
            show('');
            try {
                report(await post(url, ids));
            } catch (failure) {
                show(failure.message);
            }
        };

        assign?.addEventListener('click', () => {
            const container = document.getElementById('react-udw');
            const module = window.ibexa?.modules?.UniversalDiscovery;
            if (!container || !module || !window.ReactDOMClient || !window.React || !root.dataset.udwConfig) {
                show(trans('usage.failed', {}, 'The change could not be made.'));

                return;
            }
            const udw = window.ReactDOMClient.createRoot(container);
            const close = () => udw.unmount();
            udw.render(window.React.createElement(module, {
                ...JSON.parse(root.dataset.udwConfig),
                multiple: true,
                title: trans('usage.udw_title', {}, 'Choose the contents to give this entry to'),
                onConfirm: (items) => {
                    close();
                    const ids = items.map((item) => Number(item.ContentInfo.Content._id));
                    if (ids.length > 0) {
                        run(root.dataset.assignUrl, ids);
                    }
                },
                onCancel: close,
            }));
        });

        const refresh = () => {
            if (unassign) {
                unassign.disabled = checked().length === 0;
            }
        };
        root.addEventListener('change', (event) => {
            if (event.target.classList?.contains('masilia-taxonomy-usage__check')) {
                refresh();
            }
        });

        const modalElement = root.querySelector('.masilia-taxonomy-usage__modal');
        const modal = modalElement && window.bootstrap ? new window.bootstrap.Modal(modalElement) : null;
        unassign?.addEventListener('click', () => {
            const ids = checked();
            if (ids.length === 0) {
                return;
            }
            modalElement.querySelector('.masilia-taxonomy-usage__confirm').textContent = trans('usage.unassign_confirm', { count: ids.length }, `Take this entry off the ${ids.length} checked contents?`);
            modal.show();
        });
        modalElement?.querySelector('.masilia-taxonomy-usage__confirm-button').addEventListener('click', () => {
            modal.hide();
            run(root.dataset.unassignUrl, checked());
        });
    };

    const scan = () => document.querySelectorAll('.masilia-taxonomy-usage').forEach(setup);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', scan);
    } else {
        scan();
    }
})();
