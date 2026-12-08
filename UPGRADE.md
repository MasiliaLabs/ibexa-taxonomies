# Upgrade guide

What to change in your project when you move to a version that breaks something. The full list of changes is in the [CHANGELOG](CHANGELOG.md).

## From the builds where entries were rows of `masilia_taxonomy_entries`

Entries are now content items and the table is dropped. Breaking:

- **Entry ids are content ids.** Stored ids (REST clients, bookmarks, your own tables) must be replaced. Landing URLs and identifiers do not change. The migration `Version20261211000000` re-keys `masilia_taxonomy_assignments.entry_id` through the `content_id` of every row and refuses to run if a row has none; `Version20261212000000` then drops the table (its `down` recreates it empty).
- **Run first, in this order**: give every entry its content (`masilia:taxonomies:create-contents` of the previous build), then make the location tree mirror the old hierarchy (move each entry content under the content of its parent entry, roots under the folder of the taxonomy: no committed command does it, the one used on the dev site, `build-tree`, was a one-off), then `doctrine:migrations:migrate`, then **`ibexa:reindex`** (the indexed values of the assignments changed).
- **Entry content types must be containers**: run a migration that sets `is_container: true` on `taxonomy_entry_<name>` and removes the former `parent` field (`302`, `303` in the host recipe); the package refuses to switch the flag off.
- **Configuration**: `field_mappings` no longer takes `parent`, `icon`, `color`; remove them.
- **GraphQL**: the root queries `taxonomyEntry` / `taxonomyEntries` do not exist (no hook in Ibexa OSS); entries are reached through the taxonomy fields of contents.
- **API**: `contentId`, `icon` and `color` are removed from the value objects, the REST payloads and the GraphQL type. The remote id of an entry created by `import-from-content` and `convert-field` is `taxonomy-<remote id of the source content>`.
- **Commands**: `create-contents`, `remove-orphans` and `build-tree` are gone; use `masilia:taxonomies:check [--fix]`.
- **Permissions**: editors who create entries also need `content/create`, `edit`, `publish` on the section `taxonomies` (see the README).
- **Admin**: the page `/taxonomies/<name>`, its routes (`masilia.ibexa_taxonomies.tree`, `…entry.new`, `…entry.edit`) and its JSON API (`…api.data`, `move`, `delete`, `contents`, `assign`) are gone: the menu opens the folder of the taxonomy in the standard location view. Links to those routes must point to `ibexa.content.view`. The project no longer needs `@dnd-kit/*` for this package, nor `masilia/ibexa-admin-kit`; rebuild the admin assets (`ibexa:encore:compile`).
- **Trash**: an entry can now be sent to the trash (it was refused); its assignments, and those of what is below, are removed.
- Clear the caches: `cache:clear` and `cache:pool:clear --all`.
