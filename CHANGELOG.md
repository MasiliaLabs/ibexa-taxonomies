# Changelog

All notable changes to `masilia/ibexa-taxonomies` are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/) (before 1.0, a minor version may contain breaking changes).

## [Unreleased]

### Added
- **A taxonomy tree on the left of the folder and entry views** (React, the stack of the admin kit): lazy levels, search in every language, language switch, drag and drop (and keyboard) into an entry or between siblings, bulk move and delete, add child, context menu, hidden entries greyed. Admin `content_view` rule `IsTaxonomyLocationMatcher`; the tabs *Locations*, *Relations* and *Versions* are hidden on entries; the identifier of a new entry is filled from its name.
- **Manual order** of siblings by location priority (new entries go last), `masilia:taxonomies:reorder`, `TaxonomyServiceInterface::moveEntryRelativeToSibling` with its events, `loadChildren` / `countChildren` paging, `loadEntryByContentId`.
- The **Content** tab of an entry (replaces *Used by*): paginated, **Assign** and **Unassign** from the tab; settings `admin_ui.contents_limit`, `admin_ui.delete_subtree_size_limit`; per taxonomy `register_main_menu` and `assigned_content_tab`.
- The **field widget** of the content form: chips, a tree dialog with search, branch limit and `maxEntries`, *Add an entry* inside it.
- Migrations: a field value can name entries by identifier (`taxonomy` + `identifiers`).
- Search: the criterion `TaxonomyNoEntries` (legacy and Solr).
- REST: `PATCH` an entry, children, load by content id, paged lists, bulk delete and bulk move, assignments of a content, assign to / unassign from contents.
- GraphQL: one root field per taxonomy on `Domain` (`name`, `label`, `count`, `entry`, `entries`).
- `masilia:taxonomies:install`: creates the group, section, entry type, folder and public read role of a taxonomy.
- **Suggestions by embeddings** (needs Solr 9.8+): the Solr document of an entry carries the vector of its names and descriptions (`masilia_taxonomy.search.index_embeddings`), `EntryEmbedding` and `EntrySimilarity` (contracts), the endpoint `POST /api/masilia/taxonomies/tree/{taxonomy}/suggest`, the *Suggest* button of the field widget, the assistant capability `taxonomy.suggest`; settings `suggestions.limit` and `suggestions.field_types`.
- First version: the field type `masilia_taxonomy_entry_assignment` (`maxEntries: 1` for a single choice), the search criteria `TaxonomyEntryId` / `TaxonomySubtree` (legacy and Solr) and the term aggregation, the admin menu and content tab, the policies `masilia_taxonomy/{read,manage,assign}` with the *Taxonomy* limitation, the REST API, GraphQL, the Twig functions, the Kaliop step `taxonomy_entry`, the import and convert commands and the assistant capabilities.
- `masilia:taxonomies:check [--fix]`.
- Translations of the policy and limitation labels of the role editor, and the templates the role pages need to show the *Taxonomy* limitation.

### Changed
- **Entries are content items** (one container content type per taxonomy, the hierarchy is the location tree under a folder per taxonomy). The table `masilia_taxonomy_entries` is gone; the id of an entry is its content id. Tag and category forms are the standard content forms.
- `field_mappings` lost `parent`, `icon` and `color`; entries have no icon or color; `contentId` is no more in the value objects, REST and GraphQL (the id is the content id).
- **The admin works in the standard location view**: the menu items open the taxonomy folder, whose left column is the taxonomy tree of the package; entries are created, edited, hidden and trashed with the standard forms and menus. Sending an entry to the trash is allowed and takes its assignments (and those of its subtree) away.
- Hidden entries stay valid on the contents that use them (they are marked, not dropped), and the Solr index of the contents that use an entry follows its move, rename, trash and delete without a reindex.
- Reads over REST, GraphQL and the tree API apply the *Taxonomy* limitation; "Add an entry" honours the branch limit of the field.
- The aggregation `TaxonomyEntryTermAggregation` is documented as Solr only.
- The package requires `masilia/ibexa-admin-kit` again (the tree and the widget are built on it).
- The *Create content* list offers an entry type only below its own taxonomy, and creating an entry content outside the folder of its taxonomy is refused.

### Removed
- `TaxonomyTreeRoots` (the content tree is no longer rooted on the folders: the taxonomy tree replaces it) and `IsEntryContentMatcher`.
- `masilia:taxonomies:create-contents` and `remove-orphans` (replaced by `check`), the content synchronizer and the parent form extension.
- The React page of the taxonomy (table, dialogs, drag and drop) and its admin JSON API except `create` (used by "Add an entry"), the redirect of an entry's view to that page, the bulk-assign dialog (the assistant's `taxonomy.assign_many` and the content form remain), and the requirement of `masilia/ibexa-admin-kit` and `@dnd-kit`.
