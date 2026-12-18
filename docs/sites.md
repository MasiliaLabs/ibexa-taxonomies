# Entries per site (scopes)

The details behind the [README](../README.md). See also [Configuration](configuration.md) and [Permissions](permissions.md).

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
- **Permissions follow the site**: the values of the *Taxonomy* limitation, and the policies to give the editors of a site, are in [Permissions](permissions.md#permissions-follow-the-site).
- In the content form the picker offers the entries of the site of the content (found through `masilia/ibexa-sites` from its location), and adding an entry of another site to a content through the bulk assignment is refused. A content with a location in several sites may carry the entries of each: the picker offers all of them (labelled with their site) and has a *Site* switch.
- **Menu**: the taxonomies are a **Taxonomies** section of the Content menu (like Settings), one item per taxonomy the user may read.
- An entry cannot move, or be ordered, into another site. `masilia:taxonomies:check` reports an entry in no site folder, and identifiers that are twice in a site.
- **A content takes the entries of its own site**: the picker, the tree, the search and the suggestions of the content form offer only that site's entries (the widget sends the site of the content), the assistant and the REST API take an optional `scope` when they create an entry, and publishing a content whose field holds an entry of another site is refused, whatever the way in. A content that is in no registered site, and an entry that is in none yet (before the split), are left alone.
- **Entries in the wrong taxonomy** (a vocabulary that mixed two kinds of entries): `masilia:taxonomies:move-entries <map.yml> [--dry-run]`, with a list such as `{ from: tags:summit, to: formats, scope: mattcch_group }` (a copy in the other taxonomy, the contents follow in the field of that taxonomy, the original goes) or `{ from: categories:policy, into: topics:policy, scope: mattcch_group }` (a merge). An entry with a parent can only be merged (`into`), `--user=<login>` (default `admin`) says who makes the changes. The type of each content must have a field for the target taxonomy; run it again and what was moved is not found. To rename a taxonomy, change its key in the configuration, then update (migration) the entry type and its marker setting, the fields and the folders; the guard on the marker accepts it because the old name is no longer configured.
- **Moving a global taxonomy to sites**: list the taxonomy under the sites, run `masilia:taxonomies:install`, then `masilia:taxonomies:split-by-scope <taxonomy> [--dry-run]`. For each site it copies the entries its contents use (with the entries above them: identifier, names, descriptions, image) into the site's folder and gives the contents the copy, in every version. The originals stay, so nothing is lost; run it again and it finds the copies. Contents in no site are reported and keep the original. When satisfied, `--purge-legacy` deletes the originals that nothing uses. Take a backup of the database first, and run `ibexa:reindex` afterwards (the contents concerned are handed to the indexer).
