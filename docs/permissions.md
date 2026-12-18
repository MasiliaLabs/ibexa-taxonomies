# Permissions

The details behind the [README](../README.md). The module is `masilia_taxonomy` (`read`, `manage`, `assign`) with the limitation *Taxonomy*; see also [Entries per site](sites.md) for the per-site values.

## Who may create entries

A user needs the policy `masilia_taxonomy/manage` (limited to the taxonomies it should reach) for the service, the REST API and the "Add an entry" button of the content form, **and** the content policies `read`, `create`, `edit`, `publish`, `remove`/`cleanup` as needed on the section `taxonomies`, as the tree and the forms are the standard ones of Ibexa. The entry picker, the *Content* tab and the suggestions need `masilia_taxonomy/assign` to change what a content holds; the REST and GraphQL reads, the tree API, the assistant's `taxonomy.list` / `taxonomy.find` and the menu apply `masilia_taxonomy/read` with the Taxonomy limitation, and the service itself does not check reads (the front office, Twig and the field views read it as a visitor).

## Permissions follow the site

The values of the *Taxonomy* limitation are `tags` (every site) or `tags:<site>` (one site), validated against the configuration; a role of one site passes a check on the taxonomy as a whole (it sees the taxonomy) but not one on another site's entries. Give the editors of a site `masilia_taxonomy/read|manage` limited to `tags:<site>` **and** the content policies `create`/`edit`/`publish`/`remove` with a *Subtree* limitation on the folder of the site, so that the native forms agree (Ibexa has no siteaccess limitation on content). To keep the editors of a site from **reading** the entries of the other sites in Ibexa's own views, give them `content/read` and `content/versionread` with a *Subtree* limitation on the same folders (a role of its own: a limitation on the *assignment* of a role such as "Editor" is ANDed with all its policies, and policies of different roles add up).
