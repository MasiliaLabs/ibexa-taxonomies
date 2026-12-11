# Upgrade guide

What to change in your project when you move to a version that breaks something. The full list of changes is in the [CHANGELOG](CHANGELOG.md).

## From the build with the native content tree

- **Order**: siblings are now in a manual order (location priority). Run `php bin/console masilia:taxonomies:reorder` once (`--by-name` gives the alphabetical order; `--dry-run` shows what it would change). New entries go last whatever the default sort of their type (the package sets the sort of each new entry's location to priority); `masilia:taxonomies:install` creates new taxonomies with priority sort on the type and the folder. The folders of an older recipe may keep another sort: `reorder` fixes them too.
- **Caches**: the entry reader cache has a new key (`.v2`): purge the app cache pool (`cache:pool:clear cache.redis`, or `--all`) after the update, then `cache:clear`.
- **Admin**: the tree of the admin is the taxonomy tree. `TaxonomyTreeRoots` (the config resolver that rooted the content tree on the folders) and `IsEntryContentMatcher` are removed; if you referenced them, drop the references. The package requires `masilia/ibexa-admin-kit` again, and `@headless-tree/core` and `@headless-tree/react` in the project's `package.json`; rebuild the assets (`ibexa:encore:compile`) and hard-reload the browser.
- **Tabs**: *Used by* is now *Content* (assign and unassign from it); entry views have no *Locations*, *Relations* or *Versions* tab.
- **GraphQL**: root fields exist now on `Domain` (one per taxonomy); regenerate the schema (`ibexa:graphql:generate-schema`).
- **REST**: new endpoints (PATCH, children, bulk, assignments, content id) and the Taxonomy limitation applies to reads; clients that read without the right now get 403.
- **Aggregation**: `TaxonomyEntryTermAggregation` works on Solr only; the legacy engine has no aggregation API.
- **Solr 9 (only to use the suggestions)**: the suggestions need Solr 9.8 or later with the dense vector fields. For a new core, generate the configuration with `vendor/ibexa/solr/bin/generate-solr-config.sh --solr-version=9.8.1` (the script downloads Solr unless `--solr-install-dir` is given), keep your language analysers, point the container or the server at the new core and run `ibexa:reindex`; the production Solr is a separate operation. Then declare the embedding model (see the README, *Embeddings*; `field_suffix` ends in `_dv`), set `masilia_taxonomy.search.index_embeddings` to true and reindex again. Without these settings nothing changes: the *Suggest* button is not shown.

## From the builds where entries were rows of `masilia_taxonomy_entries`

Entries are now content items and the table is dropped. Breaking:

- **Entry ids are content ids.** Stored ids (REST clients, bookmarks, your own tables) must be replaced. Landing URLs and identifiers do not change. The migration `Version20261211000000` re-keys `masilia_taxonomy_assignments.entry_id` through the `content_id` of every row and refuses to run if a row has none; `Version20261212000000` then drops the table (its `down` recreates it empty).
- **Run first, in this order**: give every entry its content (`masilia:taxonomies:create-contents` of the previous build), then make the location tree mirror the old hierarchy (move each entry content under the content of its parent entry, roots under the folder of the taxonomy: no committed command does it, the one used on the dev site, `build-tree`, was a one-off), then `doctrine:migrations:migrate`, then **`ibexa:reindex`** (the indexed values of the assignments changed).
- **Entry content types must be containers**: run a migration that sets `is_container: true` on `taxonomy_entry_<name>` and removes the former `parent` field (`302`, `303` in the host recipe); the package refuses to switch the flag off.
- **Configuration**: `field_mappings` no longer takes `parent`, `icon`, `color`; remove them.
- **GraphQL**: see the root fields of `Domain` above.
- **API**: `contentId`, `icon` and `color` are removed from the value objects, the REST payloads and the GraphQL type. The remote id of an entry created by `import-from-content` and `convert-field` is `taxonomy-<remote id of the source content>`.
- **Commands**: `create-contents`, `remove-orphans` and `build-tree` are gone; use `masilia:taxonomies:check [--fix]`.
- **Permissions**: editors who create entries also need `content/create`, `edit`, `publish` on the section `taxonomies` (see the README).
- **Admin**: the page `/taxonomies/<name>`, its routes (`masilia.ibexa_taxonomies.tree`, `…entry.new`, `…entry.edit`) and its JSON API (`…api.data`, `move`, `delete`, `contents`, `assign`) are gone: the menu opens the folder of the taxonomy in the standard location view. Links to those routes must point to `ibexa.content.view`. The project no longer needs `@dnd-kit/*` for this package, nor `masilia/ibexa-admin-kit`; rebuild the admin assets (`ibexa:encore:compile`).
- **Trash**: an entry can now be sent to the trash (it was refused); its assignments, and those of what is below, are removed.
- Clear the caches: `cache:clear` and `cache:pool:clear --all`.
