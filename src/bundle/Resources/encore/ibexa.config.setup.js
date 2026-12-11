const path = require('path');

// The tree component (headless-tree) comes from the project's own modules: a package installed by a link (while it is developed) has its
// sources outside of the project, where webpack and TypeScript do not look for what they import. The aliases point at the project's modules, at
// their `dist` folder (the script, and the types next to it).
module.exports = (Encore) => {
    const modules = path.resolve(process.cwd(), 'node_modules/@headless-tree');

    Encore.addAliases({
        '@headless-tree/core': path.join(modules, 'core/dist'),
        '@headless-tree/react': path.join(modules, 'react/dist'),
    });
};
