const path = require('path');

module.exports = (ibexaConfig, ibexaConfigManager) => {
    // The "Add an entry" button under a taxonomy field of the content edit form.
    ibexaConfigManager.add({
        ibexaConfig,
        entryName: 'ibexa-admin-ui-content-edit-parts-js',
        newItems: [path.resolve(__dirname, '../public/admin/js/taxonomy-create.js')],
    });
};
