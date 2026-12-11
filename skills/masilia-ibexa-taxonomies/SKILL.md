---
name: masilia-ibexa-taxonomies
description: Tags and categories for Ibexa 5 with masilia/ibexa-taxonomies (entries are content items under a folder per taxonomy, field type masilia_taxonomy_entry_assignment, TaxonomyEntryId and TaxonomySubtree search criteria, admin tree, manual order, embeddings suggestions on Solr 9, REST, GraphQL, policies masilia_taxonomy, import from tag/category contents, taxonomy.* assistant capabilities). Use whenever the user talks about tags, categories or taxonomies in Ibexa, a taxonomy field, `masilia:taxonomies:*` commands, or masilia/ibexa-taxonomies, even without the package name.
---

# masilia/ibexa-taxonomies

An entry is a **content item** of the type `taxonomy_entry_<name>` (a container; fields `name`, `identifier`, optional `description`, `image`); the hierarchy is the location tree under the folder `taxonomy_<name>_folder` (section `taxonomies`). The entry id is its content id. There is no table of entries. A content has entries through a field of type `masilia_taxonomy_entry_assignment` whose settings are `taxonomy` and `maxEntries` (1 for a single entry); assignments are stored per version in `masilia_taxonomy_assignments`.

- Add a field to a content type with the setting `taxonomy: tags` (Kaliop: `type: masilia_taxonomy_entry_assignment`, `field-settings: {taxonomy: tags}`).
- Set up a new taxonomy with `masilia:taxonomies:install <name> --label=<Label> [--dry-run]` (group, section, entry type, folder `taxonomy_<name>_folder`, public read role; idempotent; prints the config to add), or with Kaliop migrations (content type group, section, container entry type, folder).
- Entries by migration: step `taxonomy_entry` (create / update / delete, with references). Through code: `TaxonomyServiceInterface` (create, update, move, delete; checks `masilia_taxonomy/manage`).
- Move from relation lists: `masilia:taxonomies:import-from-content --taxonomy=tags --content-type=tag --root-remote-id=<folder>` then `masilia:taxonomies:convert-field --content-type=article --from=tags --to=taxonomy_tags` (both idempotent, `--dry-run`). Reindex Solr after a conversion.
- Search: `TaxonomyEntryId` / `TaxonomySubtree` (an entry and its descendants) work on legacy and Solr.
- Permissions: `masilia_taxonomy/read|manage|assign` with the *Taxonomy* limitation; creating entries in the forms also needs content create/edit/publish on the section `taxonomies`.
- The admin: Admin → Tags opens the taxonomy folder in the standard location view; its left column is the **taxonomy tree** of the package (search, drag and drop into an entry or between siblings, bulk move/delete, add child, language switch); the right side is the native view. The *Content* tab lists, assigns and unassigns the contents that use an entry. Siblings are in **manual order** (location priority, new entries last; `masilia:taxonomies:reorder` for existing ones).
- The field in the content form is chips + a tree dialog (+ *Add an entry*); with embeddings on it also has *Suggest*.
- Suggestions: need Solr 9.8+, an `embedding_models` entry with `embedding_provider: masilia_ai` and `field_suffix: '1536_dv'` (ends in `_dv`), `masilia_taxonomy.search.index_embeddings: true` and `ibexa:reindex`; the embedding provider is in `masilia/ibexa-ai` (`masilia_ibexa_ai.embeddings`). Capability `taxonomy.suggest`; endpoint `POST /api/masilia/taxonomies/tree/<taxonomy>/suggest`.
- REST has update, children, bulk move/delete, assign/unassign to contents; GraphQL has one root field per taxonomy on `Domain`; migrations can name entries by `identifiers`.
- Native operations refused on entry contents: copy, a second location, moving out of the taxonomy folder. Deleting or trashing an entry takes the assignments of its subtree away (a restore brings back that entry only, without assignments).
- Check the consistency with `masilia:taxonomies:check [--fix]`. Reads go through the repository (never Solr, which lags) and are cached per taxonomy; after writing entries by SQL purge `cache:pool:clear --all`.
- A block package that renders every field (`masilia/ibexa-blocks`) needs the assignment type under `fields.ignored_types`.
