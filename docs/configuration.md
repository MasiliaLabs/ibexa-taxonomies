# Configuration

The details behind the [README](../README.md): the setup of the content, then the configuration of the bundle. See also [Entries per site](sites.md) for the lists of sites, and [Embeddings](embeddings.md) for `search.index_embeddings`.

## Set up the content

For a new taxonomy, run (it only creates what is missing, so it can be run again):

```bash
php bin/console masilia:taxonomies:install topics --label=Topics     # --dry-run says what it would do
```

It creates the content type group `Taxonomy`, the section `taxonomies`, the content type `taxonomy_entry_topics` (a container: `name`, `description`, `image` and the marker field `taxonomy_entry` (identifier + parent); children sorted by priority; `--content-type=<identifier>` to name it otherwise or to give the marker to a type that exists), the folder with the remote id `taxonomy_topics_folder` under location 1, and the role *Taxonomies public read* (read on the section, given to Anonymous). The taxonomy must be in the configuration first (the setting of the marker is checked against it): the command prints the lines to add when it is not. To keep the setup in migrations instead, a project can do the same with Kaliop: the folder, the section and the role, then one content type per taxonomy with `is_container: true` and the field `taxonomy_entry` of type `masilia_taxonomy_entry` (`field-settings: {taxonomy: tags}`); run them with `php bin/console kaliop:migration:migrate --path=migrations/taxonomies`.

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
