# masilia/ibexa-taxonomies

Taxonomies (tags, categories) for Ibexa OSS 5. **An entry is a content item**: one content type per taxonomy (`taxonomy_entry_<name>`, a container), and the hierarchy is the **location tree** under one folder per taxonomy. There is no table of entries: the content tree is the single source of truth, so the content browser, the permissions, the languages and the versions of Ibexa work on entries as on any content. A field type gives the entries to other contents.

- **Entries**: fields `name` (translatable), `identifier` (unique per taxonomy, lower case `[a-z0-9_-]`), optional `description` and `image`. The id of an entry is its content id. A child is a content created under the location of its parent; moving is a native `moveSubtree`; the order of siblings is the one of the folder (name by default).
- **Field type**: `masilia_taxonomy_entry_assignment`. The setting `taxonomy` says which taxonomy the field takes, `maxEntries` how many entries at most (0 is unlimited, 1 a single choice, e.g. a category). Assignments are stored per version in `masilia_taxonomy_assignments` (they carry the usage counts and the indexed values of the search criteria).
- **Search**: criteria `TaxonomyEntryId` and `TaxonomySubtree` (an entry and what is below it), on the legacy engine and on Solr; the aggregation `TaxonomyEntryTermAggregation`.
- **Admin**: no page of its own: a menu entry per taxonomy opens the **folder of the taxonomy in the standard Ibexa location view**, whose content tree (rooted on that folder) is the tree of the entries: expand, create, edit (a language at a time), move (the *Move* button), hide, send to the trash, all native (the Ibexa tree has no drag and drop). A *Used by* tab on an entry lists the contents that use it, and a *Taxonomies* tab on any other content shows the entries it has.
- **Permissions**: module `masilia_taxonomy`, functions `read`, `manage`, `assign`, with the limitation *Taxonomy* (which taxonomies the policy reaches).
- **REST**: `/api/ibexa/v2/taxonomy/{taxonomy}/entries` (list, load by id or identifier, create, move, delete), media types `application/vnd.masilia.api.TaxonomyEntry*`.
- **GraphQL**: the type `MasiliaTaxonomyEntry` (`id`, `identifier`, `level`, `name`, `description`, `names`, `children`, `parent`, `_content`) and the taxonomy fields of the content types. There is no root query (`taxonomyEntry`, `taxonomyEntries`): Ibexa OSS has no hook for a bundle to add root fields. Read entries through the field of a content, or through REST.
- **Twig**: `masilia_taxonomy_entries(content, field, lang)`, `masilia_taxonomy_entry(taxonomy, identifier)`, `masilia_taxonomy_path(entry)`.
- **Migrations** (Kaliop): the step `taxonomy_entry` (create, update, delete).
- **Commands**: `masilia:taxonomies:check [--fix]` (entry contents outside their folder, duplicate identifiers, assignments pointing to missing entries; `--fix` removes the dangling assignments), `masilia:taxonomies:import-from-content` and `masilia:taxonomies:convert-field` (move from tag / category contents and relation lists; both take `--dry-run`).
- **Assistant** (when `masilia/ibexa-ai` is installed): `taxonomy.list`, `find`, `create_entry`, `move_entry`, `assign`, `assign_many`, `delete_entry`.

## Install

```bash
composer require masilia/ibexa-taxonomies
php bin/console doctrine:migrations:migrate
php bin/console ibexa:encore:compile
```

Enable `Masilia\Bundle\IbexaTaxonomies\MasiliaIbexaTaxonomiesBundle`, import `@MasiliaIbexaTaxonomiesBundle/Resources/config/routes.yaml` (and `rest_routes.yaml` with the prefix `%ibexa.rest.path_prefix%`).

## Set up the content (Kaliop recipe)

The tree of the admin is rooted on the folders of the taxonomies by a config resolver of the package (`TaxonomyTreeRoots` adds their locations to `content_tree_module.contextual_tree_root_location_ids`; nothing to configure). The package does not create content types or folders; a project does it once with migrations (the host of this repository has them in `ibexa/migrations/taxonomies/`):

1. a content type group, a section `taxonomies`, a folder per taxonomy under location 1 with the remote id `taxonomy_<name>_folder`, and a role that lets the visitors read the section (`300`);
2. one content type per taxonomy, `taxonomy_entry_<name>`, with `is_container: true` and the fields `name`, `identifier`, and optionally `description`, `image` (`301`; `302` sets the container flag on types that exist already, `303` removes a former `parent` field).

Run them with `php bin/console kaliop:migration:migrate --path=migrations/taxonomies`.

## Configure

```yaml
masilia_ibexa_taxonomies:
    taxonomies:
        tags: Tags                          # name: label, or name: { label, content_type, parent_location_remote_id, field_mappings }
        categories: Categories
    landing:                                # a page per entry: /tags/<identifier>
        tags: { path_prefix: tags }
    siteaccess_taxonomies:                  # by siteaccess or group; a siteaccess without rule uses all
        mattcch_group: [tags]
```

`field_mappings` names the fields of the content type that carry `identifier`, `name` and, optionally, `description` and `image` (defaults: the fields of those names).

## Who may create entries

A user needs the policy `masilia_taxonomy/manage` (limited to the taxonomies it should reach) for the service, the REST API and the "Add an entry" button of the content form, **and** the content policies `read`, `create`, `edit`, `publish`, `remove`/`cleanup` as needed on the section `taxonomies`, as the tree and the forms are the standard ones of Ibexa. The entry picker reads the repository as the service, after the `masilia_taxonomy/read` check.

## Rules kept for you

Native operations that would break a taxonomy are refused for entry contents: copy, a second location, moving an entry out of its taxonomy's folder, switching the entry type off as container, removing its `identifier` or `name` field. Sending an entry to the trash (or deleting it) takes the assignments of the entry and of everything below it off the contents; restoring it from the trash brings back that entry only (what was below stays in the trash until restored too), without its assignments. In the *Create content* list, an entry's type is offered only below its own taxonomy, and an entry cannot be created outside its taxonomy's folder.

## Layout

`src/contracts` (what other packages use), `src/lib` (services, the read model on locations, persistence, field types), `src/bundle` (Symfony wiring, admin, REST, commands). Entries are read from the repository (never from the search index, which lags behind writes), breadth first, and cached per taxonomy in `cache.app.taggable` with the tag `masilia-taxonomy-tree-<taxonomy>`; the content and location events of entries purge it.
