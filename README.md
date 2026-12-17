# masilia/ibexa-taxonomies

[![CI](https://github.com/MasiliaLabs/ibexa-taxonomies/actions/workflows/ci.yml/badge.svg)](https://github.com/MasiliaLabs/ibexa-taxonomies/actions/workflows/ci.yml)
[![Latest version](https://img.shields.io/packagist/v/masilia/ibexa-taxonomies.svg)](https://packagist.org/packages/masilia/ibexa-taxonomies)
[![PHP](https://img.shields.io/packagist/php-v/masilia/ibexa-taxonomies.svg)](https://packagist.org/packages/masilia/ibexa-taxonomies)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

Taxonomies (tags, categories) for Ibexa OSS 5. **An entry is a content item**: one content type per taxonomy (a container, which carries the field `masilia_taxonomy_entry`), and the hierarchy is the **location tree** under one folder per taxonomy. There is no table of entries: the content tree is the single source of truth, so the content browser, the permissions, the languages and the versions of Ibexa work on entries as on any content. A field type gives the entries to other contents.

- **Entries**: fields `name` (translatable), optional `description` and `image`, and the marker field `masilia_taxonomy_entry`, which holds the **identifier** (unique per taxonomy, lower case `[a-z0-9_-]`) and the **parent** entry (a read-only copy of the location tree, which stays the truth: it is not edited in the form; move an entry with Move or drag and drop in the tree, and `check --fix` rewrites a wrong copy). The id of an entry is its content id. A child is a content created under the location of its parent; moving is a native `moveSubtree`. **Siblings are in a manual order** (the location priority; a new entry goes last); `masilia:taxonomies:reorder` sets it once on existing entries, the service has `moveEntryRelativeToSibling`.
- **Which content type is the type of a taxonomy**: the one that carries the field `masilia_taxonomy_entry` (setting `taxonomy`: the name of the taxonomy; holds the identifier and the parent of the entry, shown in the content form, one per type, one type per taxonomy). The field is added in the content type editor like any other. A taxonomy of the configuration with no such type is *not installed* (`masilia:taxonomies:check` says so), and a type that has contents keeps its marker: removing it or changing its taxonomy is refused.
- **Field type**: `masilia_taxonomy_entry_assignment`. The setting `taxonomy` says which taxonomy the field takes, `maxEntries` how many entries at most (0 is unlimited, 1 a single choice, e.g. a category), `rootEntryId` limits it to a branch. Assignments are stored per version in `masilia_taxonomy_assignments` (they carry the usage counts and the indexed values of the search criteria). In a **migration** a field value can name entries by identifier: `{taxonomy: tags, identifiers: [solar, hydrogen]}`.
- **Search**: criteria `TaxonomyEntryId`, `TaxonomySubtree` (an entry and what is below it) and `TaxonomyNoEntries` (contents of a taxonomy field without entry), on the legacy engine and on Solr; the aggregation `TaxonomyEntryTermAggregation` is **Solr only** (the legacy engine has no aggregation API).
- **Admin tree**: on the folder of a taxonomy and on every entry, the left column of the standard location view is the **taxonomy tree** (React) instead of the content tree: lazy levels, the current entry opened, a search box (names in every language), a language switch, drag and drop into an entry or between siblings (keyboard too), multi-select with bulk *Move* and *Delete* (not over `delete_subtree_size_limit`), *Add an entry* and a context menu per node, hidden entries greyed, width kept in a cookie. The right side is the native view and tabs; a menu entry per taxonomy, under *Content › Taxonomies*, opens the folder (`register_main_menu: false` hides it).
- **Content tab** (*Content*, `assigned_content_tab: false` hides it): the contents that use the entry, paginated (`masilia_taxonomy.admin_ui.contents_limit`), with **Assign** (a multi-select Universal Discovery) and **Unassign** (with a confirmation). Entry views have no *Locations*, *Relations* or *Versions* tab; the identifier of a new entry is filled from its name.
- **Field widget**: in the content form the field is a list of chips, a button that opens the tree of the taxonomy (search, branch limit, a single choice when `maxEntries` is 1) and, for who may manage it, *Add an entry*. With the embeddings below a **Suggest** button proposes the entries nearest in meaning to what is written in the form (add, turn down, other suggestions).
- **Suggestions** (optional): the entries are indexed in Solr with the vector of their names and descriptions; a text is compared with them. Needs **Solr 9.8+** (dense vectors), an embedding model, and the settings in *Embeddings* below. The assistant has `taxonomy.suggest`.
- **Permissions**: module `masilia_taxonomy`, functions `read`, `manage`, `assign`, with the limitation *Taxonomy* (which taxonomies the policy reaches).
- **REST** (`/api/ibexa/v2/taxonomy/...`, media types `application/vnd.masilia.api.TaxonomyEntry*`): list (paged) and load entries of a taxonomy, by id, by identifier or by content id, children, create, **update** (`PATCH`), move, **bulk move and bulk delete**, and the assignments: the entries of a content, **assign to** / **unassign from** contents. Reads and writes apply the Taxonomy limitation.
- **GraphQL**: root fields on the `Domain` query, one per taxonomy (`tags { name label count entry(identifier: "solar") { id name children _content } entries(roots: true, limit: 50) { ... } }`), the type `MasiliaTaxonomyEntry` and the taxonomy fields of the content types. Hidden entries only for who may manage the taxonomy.
- **Twig**: `masilia_taxonomy_entries(content, field, lang)`, `masilia_taxonomy_entry(taxonomy, identifier)`, `masilia_taxonomy_path(entry)`.
- **Migrations** (Kaliop): the step `taxonomy_entry` (create, update, delete). In a content type migration the marker is declared `type: masilia_taxonomy_entry`, `required: true`, `disable-translation: true`, `field-settings: {taxonomy: <name>}` (the identifier is its value, not a separate field); a type that had a separate `identifier` field needs its entries copied into the marker before that field is removed.
- **Commands**: `masilia:taxonomies:install <name> [--label] [--dry-run]` (creates what a taxonomy needs, see *Set up the content*), `masilia:taxonomies:reorder [--taxonomy] [--by-name] [--dry-run]`, `masilia:taxonomies:check [--fix]` (entry contents outside their folder, duplicate identifiers, assignments pointing to missing entries, a stored parent that differs from the tree; `--fix` removes the dangling assignments and rewrites the wrong parents), `masilia:taxonomies:import-from-content` and `masilia:taxonomies:convert-field` (move from tag / category contents and relation lists; both take `--dry-run`).
- **Assistant** (when `masilia/ibexa-ai` is installed): `taxonomy.list`, `find`, `create_entry`, `move_entry`, `assign`, `assign_many`, `delete_entry`, `suggest`.

## Requirements

- PHP 8.3 or later
- Ibexa OSS 5.0 (Symfony 7.4)
- MySQL or MariaDB (the migration that creates `masilia_taxonomy_assignments` stops on PostgreSQL)
- Node.js 24 and Yarn, to build the admin assets with the Ibexa Encore setup of your project, with `@headless-tree/core` and `@headless-tree/react` (`^1.8`) in its `package.json` (the taxonomy tree and the field widget are built on them)

Installed with it by Composer: [`masilia/ibexa-admin-kit`](https://github.com/MasiliaLabs/ibexa-admin-kit) (the React components of the admin).

Optional: `ibexa/graphql` (the root fields), `ibexa/solr` 5.0.4 or later (Solr search; with Solr 9.8+ the suggestions), `mrk-te/ibexa-migration-bundle2` (the Kaliop step), [`masilia/ibexa-ai`](https://github.com/MasiliaLabs/ibexa-ai) 3.1 or later (the assistant capabilities).

## Install

```bash
composer require masilia/ibexa-taxonomies
yarn add @headless-tree/core @headless-tree/react
php bin/console doctrine:migrations:migrate
php bin/console ibexa:encore:compile
```

Enable `Masilia\Bundle\IbexaTaxonomies\MasiliaIbexaTaxonomiesBundle`, import `@MasiliaIbexaTaxonomiesBundle/Resources/config/routes.yaml` (and `rest_routes.yaml` with the prefix `%ibexa.rest.path_prefix%`).

## Set up the content

For a new taxonomy, run (it only creates what is missing, so it can be run again):

```bash
php bin/console masilia:taxonomies:install topics --label=Topics     # --dry-run says what it would do
```

It creates the content type group `Taxonomy`, the section `taxonomies`, the content type `taxonomy_entry_topics` (a container: `name`, `description`, `image` and the marker field `taxonomy_entry` (identifier + parent); children sorted by priority; `--content-type=<identifier>` to name it otherwise or to give the marker to a type that exists), the folder with the remote id `taxonomy_topics_folder` under location 1, and the role *Taxonomies public read* (read on the section, given to Anonymous). The taxonomy must be in the configuration first (the setting of the marker is checked against it): the command prints the lines to add when it is not. To keep the setup in migrations instead, a project can do the same with Kaliop (the host of this repository has them in `ibexa/migrations/taxonomies/`, `300` to `305`): the folder, the section and the role, then one content type per taxonomy with `is_container: true` and the field `taxonomy_entry` of type `masilia_taxonomy_entry` (`field-settings: {taxonomy: tags}`, `305`); run them with `php bin/console kaliop:migration:migrate --path=migrations/taxonomies`.

## Configure

```yaml
masilia_ibexa_taxonomies:
    taxonomies:                             # WHAT each taxonomy is, written once, the same everywhere (the admin, the CLI and every site)
        tags: Tags                          # name: label, or name: { label, parent_location_remote_id, field_mappings, ... }
        categories: Categories
    system:                                 # what changes from one siteaccess (or siteaccess group) to the next; `default` is for all
        default:
            landing:                        # FRONT: a page per entry: /tags/<identifier>
                tags: { path_prefix: tags, per_page: 12 }
            search: { index_embeddings: false }
        site_fr_group:
            landing: { tags: { path_prefix: sujets } }     # another address on this site (an empty one: no page there)
        mattcch_group:
            taxonomies: [tags]              # WHICH taxonomies this site has: its own branch of `tags`; listed nowhere (or under `default`): shared
```

Per taxonomy, besides the label: `register_main_menu` (the admin menu item, default true) and `assigned_content_tab` (default true). Which siteaccess reads what:

| Setting (under `system.<siteaccess or group>`) | Used by | Default |
| --- | --- | --- |
| `landing.<taxonomy>.path_prefix`, `landing.<taxonomy>.per_page` | the page of an entry on a **front** siteaccess (`masilia_taxonomy_path_url` too); an empty `path_prefix` is no page there | no page; 12 per page |
| `taxonomies` (a list of names, among the ones defined at the root) | **all**: the taxonomies this site has. A taxonomy listed under a site has its own branch of entries there; listed under no site, or under `default`, it is shared by all. Never `default` and a site together | shared |
| `admin_ui.contents_limit`, `admin_ui.delete_subtree_size_limit` | the **admin** siteaccesses: page size of the *Content* tab; an entry with this many entries in its subtree or more is not deleted from the tree or the REST API | 100, 100 |
| `suggestions.limit`, `suggestions.field_types` | the **admin** content form (*Suggest*, the assistant): how many entries, and the fields (`ibexa_string`, `ibexa_text`, `ibexa_richtext`) whose text is compared | 3 |
| `search.index_embeddings` | **all**: read when a content is indexed, whatever siteaccess saves it; the index is shared by the sites, so say it under `default` | false |

An admin siteaccess has no site: it reads the sites the user may read (the policies decide), so the definitions at the root `taxonomies` and the data are the same for every siteaccess, and the admin and the CLI read the lists of all the sites at once. The settings above are read for the current siteaccess, then for its groups, then `default`.

`field_mappings` names the fields of the content type that carry `name` and, optionally, `description` and `image` (defaults: the fields of those names).

## Entries per site (scopes)

By default a taxonomy is shared: every site has the same entries. List a taxonomy under a site (`system.<site>.taxonomies`) and that site has **its own branch**: one folder per site below the folder of the taxonomy (`Tags / <site> / entries`), and the identifier of an entry is free in its site, not in the taxonomy. The sites of a taxonomy are the ones that list it (the *scopes* below); there is no other key.

```yaml
masilia_ibexa_taxonomies:
    taxonomies:
        tags: Tags
    system:
        site_group:    { taxonomies: [tags] }      # identifiers of the sites (masilia/ibexa-sites), or any key that you resolve yourself
        mattcch_group: { taxonomies: [tags] }
```

A taxonomy listed under `default` and under a site fails when the container is built, and so does a name that is not defined at the root.

- `masilia:taxonomies:install tags [--scope=<site>]…` makes the folders (`taxonomy_<name>_<site>_folder`); without `--scope` it makes one for each site that lists it. An entry is made in the folder of a site (or below an entry of it), never directly in the folder of the taxonomy: the folder of a site is not an entry and is not the parent of its top entries.
- **Which site is the current one**: `Masilia\Contracts\IbexaSites\CurrentSite` when `masilia/ibexa-sites` is installed, else the siteaccess and its groups. On a front site the lists, the lookup by identifier and the landing pages (`/tags/<identifier>`) see that site's entries only. An **admin siteaccess has no site, whichever site it belongs to**: there the site comes from what the user may read (the policies decide, as in Ibexa's own taxonomy), so the lists show every site the user may read, the tree has a *Site* switch when they may read several, and the menu item of a user of one site opens that site's folder. `loadEntryByIdentifier`, `loadRoots`, `loadAllEntries`, `countAllEntries` take an optional `$scope`; `TaxonomyEntry::$scope` is the site of an entry (null: a global taxonomy, or an entry in no site yet).
- **Permissions follow the site**: the values of the *Taxonomy* limitation are `tags` (every site) or `tags:<site>` (one site), validated against the configuration; a role of one site passes a check on the taxonomy as a whole (it sees the taxonomy) but not one on another site's entries. Give the editors of a site `masilia_taxonomy/read|manage` limited to `tags:<site>` **and** the content policies `create`/`edit`/`publish`/`remove` with a *Subtree* limitation on the folder of the site, so that the native forms agree (Ibexa has no siteaccess limitation on content). To keep the editors of a site from **reading** the entries of the other sites in Ibexa's own views, give them `content/read` and `content/versionread` with a *Subtree* limitation on the same folders (a role of its own: a limitation on the *assignment* of a role such as "Editor" is ANDed with all its policies, and policies of different roles add up). The host of this repository does it in the migrations `307` (write) and `310` (read).
- In the content form the picker offers the entries of the site of the content (found through `masilia/ibexa-sites` from its location), and adding an entry of another site to a content through the bulk assignment is refused. A content with a location in several sites may carry the entries of each: the picker offers all of them (labelled with their site) and has a *Site* switch.
- **Menu**: the taxonomies are a **Taxonomies** section of the Content menu (like Settings), one item per taxonomy the user may read.
- An entry cannot move, or be ordered, into another site. `masilia:taxonomies:check` reports an entry in no site folder, and identifiers that are twice in a site.
- **A content takes the entries of its own site**: the picker, the tree, the search and the suggestions of the content form offer only that site's entries (the widget sends the site of the content), the assistant and the REST API take an optional `scope` when they create an entry, and publishing a content whose field holds an entry of another site is refused, whatever the way in. A content that is in no registered site, and an entry that is in none yet (before the split), are left alone.
- **Entries in the wrong taxonomy** (a vocabulary that mixed two kinds of entries): `masilia:taxonomies:move-entries <map.yml> [--dry-run]`, with a list such as `{ from: tags:summit, to: formats, scope: mattcch_group }` (a copy in the other taxonomy, the contents follow in the field of that taxonomy, the original goes) or `{ from: categories:policy, into: topics:policy, scope: mattcch_group }` (a merge). An entry with a parent can only be merged (`into`), `--user=<login>` (default `admin`) says who makes the changes. The type of each content must have a field for the target taxonomy; run it again and what was moved is not found. To rename a taxonomy, change its key in the configuration, then update (migration) the entry type and its marker setting, the fields and the folders; the guard on the marker accepts it because the old name is no longer configured.
- **Moving a global taxonomy to sites**: list the taxonomy under the sites, run `masilia:taxonomies:install`, then `masilia:taxonomies:split-by-scope <taxonomy> [--dry-run]`. For each site it copies the entries its contents use (with the entries above them: identifier, names, descriptions, image) into the site's folder and gives the contents the copy, in every version. The originals stay, so nothing is lost; run it again and it finds the copies. Contents in no site are reported and keep the original. When satisfied, `--purge-legacy` deletes the originals that nothing uses. Take a backup of the database first, and run `ibexa:reindex` afterwards (the contents concerned are handed to the indexer).

## Embeddings (suggestions)

Optional. Needs Solr 9.8 or later with the dense vector fields of `ibexa/solr` (regenerate the core configuration with `vendor/ibexa/solr/bin/generate-solr-config.sh` for Solr 9, and reindex) and an embedding provider, for example the one of `masilia/ibexa-ai` (`embedding_provider: masilia_ai`, configured by `masilia_ibexa_ai.embeddings`: provider openai, gemini, mistral or ollama, model, dimensions; the key is the one of the provider saved in the admin):

```yaml
ibexa:
    system:
        default:
            embedding_models:
                masilia:
                    name: text-embedding-3-small
                    dimensions: 1536
                    field_suffix: '1536_dv'        # the Solr dynamic field "*_1536_dv" (the suffix carries "_dv")
                    embedding_provider: masilia_ai
            default_embedding_model: masilia
masilia_ibexa_taxonomies:
    system:
        default:
            search: { index_embeddings: true }
```

Then run `php bin/console ibexa:reindex`: each entry gets the vector of its names and descriptions (kept in `cache.app` by the hash of the text, so a reindex calls the provider only for new text; a failing call is logged and leaves that entry without a vector). The suggestions come from `POST /api/masilia/taxonomies/tree/<taxonomy>/suggest` (used by the *Suggest* button) and from the assistant capability `taxonomy.suggest`. The query is a `EmbeddingQuery` with the value `Masilia\Contracts\IbexaTaxonomies\Search\EntryEmbedding` and the sort clause `EntrySimilarity` (Ibexa OSS has no concrete embedding query of its own).

**Privacy.** The suggestions send to the embedding provider the names and descriptions of the entries (when the index is built) and the text that the editor has written in the form (when *Suggest* is pressed, or the text of a content for the assistant's `taxonomy.suggest`); nothing else, and nothing leaves the site when no provider is configured.

## Who may create entries

A user needs the policy `masilia_taxonomy/manage` (limited to the taxonomies it should reach) for the service, the REST API and the "Add an entry" button of the content form, **and** the content policies `read`, `create`, `edit`, `publish`, `remove`/`cleanup` as needed on the section `taxonomies`, as the tree and the forms are the standard ones of Ibexa. The entry picker, the *Content* tab and the suggestions need `masilia_taxonomy/assign` to change what a content holds; the REST and GraphQL reads, the tree API, the assistant's `taxonomy.list` / `taxonomy.find` and the menu apply `masilia_taxonomy/read` with the Taxonomy limitation, and the service itself does not check reads (the front office, Twig and the field views read it as a visitor).

## Rules kept for you

Native operations that would break a taxonomy are refused for entry contents: copy, a second location, moving an entry out of its taxonomy's folder, switching the entry type off as container, removing or renaming its `name` field, un-requiring or translating the marker. Sending an entry to the trash (or deleting it) takes the assignments of the entry and of everything below it off the contents; restoring it from the trash brings back that entry only (what was below stays in the trash until restored too), without its assignments. In the *Create content* list, an entry's type is offered only below its own taxonomy, and an entry cannot be created outside its taxonomy's folder.

## Layout

`src/contracts` (what other packages use), `src/lib` (services, the read model on locations, persistence, field types), `src/bundle` (Symfony wiring, admin, REST, commands). Entries are read from the repository (never from the search index, which lags behind writes), breadth first, and cached per taxonomy in `cache.app.taggable` with the tag `masilia-taxonomy-tree-<taxonomy>`; the content and location events of entries purge it.

## Tests

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse --memory-limit=2G --no-progress
cd src/bundle/Resources/public/admin && MASILIA_ADMIN_KIT=/path/to/ibexa-admin-kit/src/bundle/Resources/public/admin node --experimental-strip-types --import ./test-hooks/register.mjs --test tree/*.test.ts
```

## Compatibility

| Package version | PHP | Ibexa |
| --- | --- | --- |
| `0.1` | 8.3+ | 5.0 |

## Support, contributing and security

- Questions and bug reports: [GitHub issues](https://github.com/MasiliaLabs/ibexa-taxonomies/issues)
- Upgrading across a breaking change: [UPGRADE.md](UPGRADE.md)
- Pull requests are welcome, see [CONTRIBUTING.md](CONTRIBUTING.md)
- Security problems: please follow [SECURITY.md](SECURITY.md) and do not open a public issue

## License

Released under the [MIT license](LICENSE). Copyright © 2026 MasiliaLabs.
