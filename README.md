# masilia/ibexa-taxonomies

Taxonomies (tags, categories) for Ibexa OSS 5, in the model of `ibexa/taxonomy` (DXP): the entries live in their own tree (table `masilia_taxonomy_entries`, a nested set), and two field types give them to contents.

- **Field type**: `masilia_taxonomy_entry_assignment`. The setting `taxonomy` says which taxonomy the field takes, `maxEntries` how many entries at most (0 is unlimited, 1 gives a single choice, e.g. a category). Assignments are stored per version in `masilia_taxonomy_assignments`.
- **Search**: criteria `TaxonomyEntryId` and `TaxonomySubtree` (an entry and what is below it), on the legacy engine and on Solr.
- **Admin**: a menu entry per taxonomy, a tree page (create, rename, move, delete, translations of names), a *Taxonomy* tab on the content view.
- **Permissions**: module `masilia_taxonomy`, functions `read`, `manage`, `assign`.
- **REST**: `/api/ibexa/v2/taxonomy/{taxonomy}/entries` (list, load by id or identifier, create, move, delete), media types `application/vnd.masilia.api.TaxonomyEntry*`.
- **Twig**: `masilia_taxonomy_entries(content, field, lang)`, `masilia_taxonomy_entry(taxonomy, identifier)`, `masilia_taxonomy_path(entry)`.
- **Commands**: `masilia:taxonomies:import-from-content` (entries from tag / category contents) and `masilia:taxonomies:convert-field` (fills a taxonomy field from the relation list it replaces); both take `--dry-run`.
- **Assistant** (when `masilia/ibexa-ai` is installed): `taxonomy.list`, `find`, `create_entry`, `move_entry`, `assign`, `delete_entry`.

## Install

```bash
composer require masilia/ibexa-taxonomies
php bin/console doctrine:migrations:migrate
php bin/console ibexa:encore:compile
```

Enable `Masilia\Bundle\IbexaTaxonomies\MasiliaIbexaTaxonomiesBundle`, import `@MasiliaIbexaTaxonomiesBundle/Resources/config/routes.yaml` (and `rest_routes.yaml` with the prefix `%ibexa.rest.path_prefix%`).

## Configure

```yaml
masilia_ibexa_taxonomies:
    taxonomies: { tags: Tags, categories: Categories }
    siteaccess_taxonomies:        # by siteaccess or group; a siteaccess without rule uses all
        mattcch_group: [tags]
```

## Layout

`src/contracts` (what other packages use), `src/lib` (services, persistence, field types), `src/bundle` (Symfony wiring, admin, REST, commands). Entries are cached in the application cache (`cache.app`) with the tag `masilia-taxonomy-entry-<id>`.
