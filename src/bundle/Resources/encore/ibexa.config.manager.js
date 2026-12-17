const path = require('path');

module.exports = (ibexaConfig, ibexaConfigManager) => {
    // The taxonomy field of the content edit form (chips, "Select" with the tree, "Add an entry") and the identifier of an entry form.
    ibexaConfigManager.add({
        ibexaConfig,
        entryName: 'ibexa-admin-ui-content-edit-parts-js',
        newItems: [
            path.resolve(__dirname, '../public/admin/field/index.tsx'),
            path.resolve(__dirname, '../public/admin/js/taxonomy-identifier.js'),
        ],
    });

    ibexaConfigManager.add({
        ibexaConfig,
        entryName: 'ibexa-admin-ui-content-edit-parts-css',
        newItems: [path.resolve(__dirname, '../public/admin/tree/tree.scss')],
    });

    // The entries of a taxonomy field in the view of a content: tags (the design system's chip, without the form's script).
    ibexaConfigManager.add({
        ibexaConfig,
        entryName: 'ibexa-admin-ui-location-view-css',
        newItems: [path.resolve(__dirname, '../public/admin/view/taxonomy-view.scss')],
    });

    // The Content tab of an entry: assign and unassign contents (location view).
    ibexaConfigManager.add({
        ibexaConfig,
        entryName: 'ibexa-admin-ui-location-view-js',
        newItems: [path.resolve(__dirname, '../public/admin/js/taxonomy-usage.js')],
    });
};
