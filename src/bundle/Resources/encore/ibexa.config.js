const path = require('path');

module.exports = (Encore) => {
    // The taxonomy tree (left of the folder and entry views) and the tree of the field picker.
    Encore.addEntry('ibexa-admin-ui-masilia-taxonomies-tree-js', [
        path.resolve(__dirname, '../public/admin/tree/index.tsx'),
    ]);
    Encore.addEntry('ibexa-admin-ui-masilia-taxonomies-tree-css', [
        path.resolve(__dirname, '../public/admin/tree/tree.scss'),
    ]);
};
