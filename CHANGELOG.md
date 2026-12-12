# Changelog

All notable changes to `masilia/ibexa-taxonomies` are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/) (before 1.0, a minor version may contain breaking changes).

## [Unreleased]

### Changed
- In the content form the identifier follows the name (new and existing entries) until the editor types in it; the parent is shown read-only.
- The marker field `masilia_taxonomy_entry` now **holds the data of the entry**: its identifier (`data_text`, sortable and searchable) and its parent entry (`data_int`). The separate `identifier` field and `field_mappings.identifier` are gone; the marker is required and not translatable. The location tree stays the truth: the parent is a read-only copy, rewritten on publish and move (the content form edits the identifier only), and `masilia:taxonomies:check` reports (`--fix` repairs) a parent that differs from the tree.

## [0.1.0] - 2026-12-11

First release: taxonomies (tags, categories) for Ibexa OSS 5.0, with entries that are content items in the native content tree.

### Added
- **Entries are content items**: one container content type per taxonomy (`taxonomy_entry_<name>` by convention when it is created: `name`, `identifier`, optional `description` and `image`), and the hierarchy is the location tree under one folder per taxonomy. There is no table of entries: the id of an entry is its content id, and the content browser, the permissions, the languages and the versions of Ibexa work on entries as they do on any content. Siblings are in a **manual order** (the location priority; a new entry goes last): `masilia:taxonomies:reorder`, and `TaxonomyServiceInterface::moveEntryRelativeToSibling` with its events.
- The **field type** `masilia_taxonomy_entry`, the marker that makes a content type the type of the entries of a taxonomy (setting `taxonomy`; no value, not shown in the content form, one per type). It is the only source of which type holds a taxonomy: there is no `content_type` option, a configured taxonomy with no marked type is "not installed" (`masilia:taxonomies:check` reports it, with a marker for an unconfigured taxonomy and two types for one taxonomy), and a type with contents cannot lose its marker or change its taxonomy. `masilia:taxonomies:install` creates the type with it, or adds it to a type that exists (`--content-type`).
- The **field type** `masilia_taxonomy_entry_assignment` (settings `taxonomy`, `maxEntries`, `rootEntryId`), with assignments stored per version in `masilia_taxonomy_assignments`; in a migration a field value can name entries by identifier (`taxonomy` + `identifiers`).
- **Search**: the criteria `TaxonomyEntryId`, `TaxonomySubtree` and `TaxonomyNoEntries` (legacy and Solr), and the aggregation `TaxonomyEntryTermAggregation` (Solr only: the legacy engine has no aggregation API).
- **A taxonomy tree on the left of the folder and entry views** of the admin (React, on `masilia/ibexa-admin-kit`): lazy levels, search in every language, language switch, drag and drop (and keyboard) into an entry or between siblings, bulk move and delete, add child, context menu. The **Content** tab of an entry lists the contents that use it (paginated) and assigns or unassigns them. Entries are created, edited, hidden and sent to the trash with the standard forms and menus of Ibexa.
- The **field widget** of the content form: chips, a tree dialog with search, the branch limit and `maxEntries`, *Add an entry* inside it.
- **Suggestions by embeddings** (optional; needs Solr 9.8+ and `ibexa/solr` 5.0.4 or later): the Solr document of an entry carries the vector of its names and descriptions (`masilia_taxonomy.search.index_embeddings`), and a *Suggest* button in the field proposes the entries nearest in meaning to what is written in the form (`POST /api/masilia/taxonomies/tree/<taxonomy>/suggest`). `EntryEmbedding` and `EntrySimilarity` are in the contracts.
- **Permissions**: the module `masilia_taxonomy` (`read`, `manage`, `assign`) and the limitation *Taxonomy*; reads over REST, GraphQL and the tree API apply it.
- **REST** (`/api/ibexa/v2/taxonomy/...`): list (paged) and load entries by id, identifier or content id, children, create, update, move, bulk move and bulk delete, and the assignments of a content (assign to and unassign from contents).
- **GraphQL**: one root field per taxonomy on `Domain` (`name`, `label`, `count`, `entry`, `entries`) and the type of an entry.
- **Twig** (`masilia_taxonomy_entries`, `masilia_taxonomy_entry`, `masilia_taxonomy_path`), the page of an entry on the sites (`landing`), and the Kaliop step `taxonomy_entry`.
- **Commands**: `masilia:taxonomies:install` (creates the group, section, entry type, folder and public read role of a taxonomy), `reorder`, `check [--fix]`, `import-from-content` and `convert-field`.
- **Assistant** (with `masilia/ibexa-ai` 3.1 or later): `taxonomy.list`, `find`, `create_entry`, `move_entry`, `assign`, `assign_many`, `delete_entry` and `suggest`.
- **Rules kept for you**: copy, a second location, moving an entry out of its taxonomy's folder, and switching the entry type off as container are refused; sending an entry to the trash removes the assignments of its subtree; a hidden entry stays valid on the contents that use it.
- Translations in English and French, per taxonomy settings `register_main_menu` and `assigned_content_tab`, and the siteaccess settings `admin_ui.contents_limit`, `admin_ui.delete_subtree_size_limit`, `suggestions.limit` and `suggestions.field_types`.

[Unreleased]: https://github.com/MasiliaLabs/ibexa-taxonomies/compare/0.1.0...HEAD
[0.1.0]: https://github.com/MasiliaLabs/ibexa-taxonomies/releases/tag/0.1.0
