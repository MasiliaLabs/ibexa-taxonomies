# Changelog

All notable changes to `masilia/ibexa-taxonomies` are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/) (before 1.0, a minor version may contain breaking changes).

## [Unreleased]

### Added
- The *Used by* tab of an entry (the contents that use it).
- First version: the field type `masilia_taxonomy_entry_assignment` (`maxEntries: 1` for a single choice), the search criteria `TaxonomyEntryId` / `TaxonomySubtree` (legacy and Solr) and the term aggregation, the admin menu and content tab, the policies `masilia_taxonomy/{read,manage,assign}` with the *Taxonomy* limitation, the REST API, GraphQL, the Twig functions, the Kaliop step `taxonomy_entry`, the import and convert commands and the assistant capabilities.
- `masilia:taxonomies:check [--fix]`.
- Translations of the policy and limitation labels of the role editor, and the templates the role pages need to show the *Taxonomy* limitation.

### Changed
- **Entries are content items** (one container content type per taxonomy, the hierarchy is the location tree under a folder per taxonomy). The table `masilia_taxonomy_entries` is gone; the id of an entry is its content id. Tag and category forms are the standard content forms.
- `field_mappings` lost `parent`, `icon` and `color`; entries have no icon or color; `contentId` is no more in the value objects, REST and GraphQL (the id is the content id).
- **The admin uses the native content tree**: the menu items open the taxonomy folder in the standard location view, whose tree (rooted on the folder by a config resolver) replaces the page of the package; entries are created, edited, moved, hidden and trashed with the standard forms and menus. Sending an entry to the trash is allowed and takes its assignments (and those of its subtree) away.
- The *Create content* list offers an entry type only below its own taxonomy, and creating an entry content outside the folder of its taxonomy is refused.

### Removed
- `masilia:taxonomies:create-contents` and `remove-orphans` (replaced by `check`), the content synchronizer and the parent form extension.
- The React page of the taxonomy (table, dialogs, drag and drop) and its admin JSON API except `create` (used by "Add an entry"), the redirect of an entry's view to that page, the bulk-assign dialog (the assistant's `taxonomy.assign_many` and the content form remain), and the requirement of `masilia/ibexa-admin-kit` and `@dnd-kit`.
