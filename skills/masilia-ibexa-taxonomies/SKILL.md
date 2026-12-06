---
name: masilia-ibexa-taxonomies
description: Tags and categories for Ibexa 5 with masilia/ibexa-taxonomies (entries in their own tree, field types masilia_taxonomy_entry / masilia_taxonomy_entry_assignment, TaxonomyEntryId and TaxonomySubtree search criteria, admin tree, REST, policies masilia_taxonomy, import from tag/category contents, taxonomy.* assistant capabilities). Use whenever the user talks about tags, categories or taxonomies in Ibexa, a taxonomy field, `masilia:taxonomies:*` commands, or masilia/ibexa-taxonomies, even without the package name.
---

# masilia/ibexa-taxonomies

Entries are rows of `masilia_taxonomy_entries` (taxonomy, identifier, names per language, parent, nested set); a content has them through a field of type `masilia_taxonomy_entry_assignment` whose settings are `taxonomy` and `maxEntries` (1 for a single entry). Assignments are stored per version.

- Add a field to a content type with the setting `taxonomy: tags` (Kaliop: `type: masilia_taxonomy_entry_assignment`, `field-settings: {taxonomy: tags}`).
- Move from relation lists: `masilia:taxonomies:import-from-content --taxonomy=tags --content-type=tag --root-remote-id=<folder>` then `masilia:taxonomies:convert-field --content-type=article --from=tags --to=taxonomy_tags` (both idempotent, `--dry-run`).
- Search: `Criterion\Field` CONTAINS works; `TaxonomyEntryId` / `TaxonomySubtree` (an entry and its descendants) work on legacy and Solr. Reindex Solr after a conversion.
- Permissions: `masilia_taxonomy/read|manage|assign`. The service refuses changes without `manage`; commands run as the user given by `--user-id` (default 14).
- Rules: identifiers are lower case `[a-z0-9_-]`, unique per taxonomy; two siblings cannot share a name in a language.
- After changing entries by SQL, purge the cache tag `masilia-taxonomy-entry-<id>` (`cache:pool:clear cache.redis`).
- A block package that renders every field (`masilia/ibexa-blocks`) needs the two types under `fields.ignored_types`.
