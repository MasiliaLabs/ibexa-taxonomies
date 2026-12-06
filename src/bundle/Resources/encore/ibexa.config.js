const path = require('path');

module.exports = (Encore) => {
    Encore.addEntry('ibexa-admin-ui-masilia-taxonomies-react-js', [
        path.resolve(__dirname, '../public/admin/taxonomies/index.tsx'),
    ]);
    Encore.addEntry('ibexa-admin-ui-masilia-taxonomies-react-css', [
        path.resolve(__dirname, '../public/admin/taxonomies/taxonomies.scss'),
    ]);
};
