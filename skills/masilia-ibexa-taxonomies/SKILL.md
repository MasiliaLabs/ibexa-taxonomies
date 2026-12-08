---
name: masilia-ibexa-taxonomies
description: Tags and categories for Ibexa 5 with masilia/ibexa-taxonomies (entries are content items under a folder per taxonomy, field type masilia_taxonomy_entry_assignment, TaxonomyEntryId and TaxonomySubtree search criteria, admin tree, REST, policies masilia_taxonomy, import from tag/category contents, taxonomy.* assistant capabilities). Use whenever the user talks about tags, categories or taxonomies in Ibexa, a taxonomy field, `masilia:taxonomies:*` commands, or masilia/ibexa-taxonomies, even without the package name.
---

# masilia/ibexa-taxonomies

An entry is a **content item** of the type `taxonomy_entry_<name>` (a container; fields `name`, `identifier`, optional `description`, `image`); the hierarchy is the location tree under the folder `taxonomy_<name>_folder` (section `taxonomies`). The entry id is its content id. There is no table of entries. A content has entries through a field of type `masilia_taxonomy_entry_assignment` whose settings are `taxonomy` and `maxEntries` (1 for a single entry); assignments are stored per version in `masilia_taxonomy_assignments`.

- Add a field to a content type with the setting `taxonomy: tags` (Kaliop: `type: masilia_taxonomy_entry_assignment`, `field-settings: {taxonomy: tags}`).
- Set up a taxonomy with Kaliop: folder (remote id `taxonomy_<name>_folder`) + section + content type `taxonomy_entry_<name>` with `is_container: true` (see `migrations/taxonomies/300-303` of the host and the README).
- Entries by migration: step `taxonomy_entry` (create / update / delete, with references). Through code: `TaxonomyServiceInterface` (create, update, move, delete; checks `masilia_taxonomy/manage`).
- Move from relation lists: `masilia:taxonomies:import-from-content --taxonomy=tags --content-type=tag --root-remote-id=<folder>` then `masilia:taxonomies:convert-field --content-type=article --from=tags --to=taxonomy_tags` (both idempotent, `--dry-run`). Reindex Solr after a conversion.
- Search: `TaxonomyEntryId` / `TaxonomySubtree` (an entry and its descendants) work on legacy and Solr.
- Permissions: `masilia_taxonomy/read|manage|assign` with the *Taxonomy* limitation; creating entries in the forms also needs content create/edit/publish on the section `taxonomies`.
- The admin has no page of its own: Admin → Tags opens the taxonomy folder in the standard location view; the native content tree (rooted on the folder by `TaxonomyTreeRoots`) is the tree of the entries. The *Used by* tab lists the contents that use an entry.
- Moving an entry is the native *Move* button (the Ibexa content tree has no drag and drop). An entry cannot be created outside its taxonomy folder.
- Native operations refused on entry contents: copy, a second location, moving out of the taxonomy folder. Deleting or trashing an entry takes the assignments of its subtree away (a restore brings back that entry only, without assignments).
- Check the consistency with `masilia:taxonomies:check [--fix]`. Reads go through the repository (never Solr, which lags) and are cached per taxonomy; after writing entries by SQL purge `cache:pool:clear --all`.
- A block package that renders every field (`masilia/ibexa-blocks`) needs the assignment type under `fields.ignored_types`.
