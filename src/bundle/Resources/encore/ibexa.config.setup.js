const path = require('path');

// The drag and drop library of the taxonomy tree. A package installed by a link (while it is developed) has its sources outside of the
// project, where webpack and TypeScript do not look for what they import: the aliases point at the project's own modules, at their
// `dist` folder. The project needs `@dnd-kit/core`, `@dnd-kit/sortable` and `@dnd-kit/utilities` (see the README).
module.exports = (Encore) => {
    const modules = path.resolve(process.cwd(), 'node_modules/@dnd-kit');

    Encore.addAliases({
        '@dnd-kit/core': path.join(modules, 'core/dist'),
        '@dnd-kit/utilities': path.join(modules, 'utilities/dist'),
    });
};
