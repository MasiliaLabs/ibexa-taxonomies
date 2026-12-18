# masilia/ibexa-taxonomies

[![CI](https://github.com/MasiliaLabs/ibexa-taxonomies/actions/workflows/ci.yml/badge.svg)](https://github.com/MasiliaLabs/ibexa-taxonomies/actions/workflows/ci.yml)
[![Latest version](https://img.shields.io/packagist/v/masilia/ibexa-taxonomies.svg)](https://packagist.org/packages/masilia/ibexa-taxonomies)
[![PHP](https://img.shields.io/packagist/php-v/masilia/ibexa-taxonomies.svg)](https://packagist.org/packages/masilia/ibexa-taxonomies)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

Taxonomies (tags, categories) for Ibexa OSS 5. **An entry is a content item**: one container content type per taxonomy (it carries the field `masilia_taxonomy_entry`), and the hierarchy is the **location tree** under one folder per taxonomy. There is no table of entries: the content tree is the single source of truth, so the content browser, the permissions, the languages and the versions of Ibexa work on entries as on any content. A field type gives the entries to other contents.

Taken on a demo site with made-up data. Click a picture to see it full size.

<table>
  <tr>
    <td width="50%"><a href="docs/images/content-tab.png"><img src="docs/images/content-tab.png" alt="The Topics taxonomy in the admin: the tree of entries on the left, and on the right the Content tab of the entry Energy with the two articles that use it"></a><br><sub>The tree of a taxonomy and the contents that use an entry.</sub></td>
    <td width="50%"><a href="docs/images/tab.png"><img src="docs/images/tab.png" alt="The Taxonomies tab of an article: the entries of the Topics and Format fields as chips with an icon, the parents in grey, each linking to its entry"></a><br><sub>The taxonomies of a content, as links to the entries.</sub></td>
  </tr>
  <tr>
    <td width="50%"><a href="docs/images/field.png"><img src="docs/images/field.png" alt="The Classification part of an article form: the entries of the Topics and Format fields as tags, with the Change, Suggest and Add an entry buttons"></a><br><sub>The field in the content form.</sub></td>
    <td width="50%"><a href="docs/images/picker.png"><img src="docs/images/picker.png" alt="The Choose entries dialog: a search box and the tree of Topics, each entry with its icon, Energy and Solar ticked"></a><br><sub>The picker of a field.</sub></td>
  </tr>
</table>

## What you get

- **A taxonomy tree in the admin**, in the look of the content tree: search, language and site switches, drag and drop, bulk move and delete, a *Content* tab with the contents that use an entry. [Details](docs/reference.md#features)
- **A field for your contents**: the entries as tags, a picker in a modal, *Add an entry* on the spot, and *Suggest* by embeddings (optional). [Details](docs/reference.md#features)
- **Entries per site**: a taxonomy can have its own branch for each site, with permissions that follow. [Entries per site](docs/sites.md), [Permissions](docs/permissions.md)
- **Search, REST, GraphQL and Twig**: criteria (legacy and Solr) and an aggregation (Solr only), a REST API, root fields per taxonomy, and `masilia_taxonomy_entries()` in your templates. [Reference](docs/reference.md#features)
- **Commands, a Kaliop step and assistant capabilities** to install, check, reorder, move and import entries. [Reference](docs/reference.md#features)

## Requirements

- PHP 8.3 or later, Ibexa OSS 5.0 (Symfony 7.4)
- MySQL or MariaDB (the migration that creates `masilia_taxonomy_assignments` stops on PostgreSQL)
- Node.js 24 and Yarn, to build the admin assets with the Ibexa Encore setup of your project, with `@headless-tree/core` and `@headless-tree/react` (`^1.8`) in its `package.json`

Installed with it: [`masilia/ibexa-admin-kit`](https://github.com/MasiliaLabs/ibexa-admin-kit). Optional: `ibexa/graphql` (the root fields), `ibexa/solr` 5.0.4 or later (Solr search; with Solr 9.8+ the suggestions), `mrk-te/ibexa-migration-bundle2` (the Kaliop step), [`masilia/ibexa-ai`](https://github.com/MasiliaLabs/ibexa-ai) 3.1 or later (the assistant).

## Install

```bash
composer require masilia/ibexa-taxonomies
yarn add @headless-tree/core @headless-tree/react
php bin/console doctrine:migrations:migrate
php bin/console ibexa:encore:compile
```

Enable `Masilia\Bundle\IbexaTaxonomies\MasiliaIbexaTaxonomiesBundle`, import `@MasiliaIbexaTaxonomiesBundle/Resources/config/routes.yaml` (and `rest_routes.yaml` with the prefix `%ibexa.rest.path_prefix%`).

## Get started

Declare a taxonomy, then create what it needs (the content type, the folder, the section and a public read role; it only creates what is missing, so it can be run again):

```yaml
masilia_ibexa_taxonomies:
    taxonomies:
        topics: Topics
```

```bash
php bin/console masilia:taxonomies:install topics --label=Topics     # --dry-run says what it would do
```

Then add a field of type `masilia_taxonomy_entry_assignment` (setting `taxonomy: topics`) to a content type: the editors choose entries in the content form. What `install` creates: [Configuration](docs/configuration.md#set-up-the-content). The settings per siteaccess, the landing pages of entries, the other options: [Configuration](docs/configuration.md#configure).

## Documentation

[Reference](docs/reference.md) · [Configuration](docs/configuration.md) · [Entries per site](docs/sites.md) · [Embeddings](docs/embeddings.md) · [Permissions](docs/permissions.md) · [CHANGELOG](CHANGELOG.md)

## Compatibility

| Package version | PHP | Ibexa |
| --- | --- | --- |
| `0.3` | 8.3+ | 5.0 |
| `0.2` | 8.3+ | 5.0 |
| `0.1` | 8.3+ | 5.0 |

## Support, contributing and security

- Questions and bug reports: [GitHub issues](https://github.com/MasiliaLabs/ibexa-taxonomies/issues)
- Upgrading across a breaking change: [UPGRADE.md](UPGRADE.md)
- Pull requests are welcome, see [CONTRIBUTING.md](CONTRIBUTING.md) (it has the commands to run the tests)
- Security problems: please follow [SECURITY.md](SECURITY.md) and do not open a public issue

## License

Released under the [MIT license](LICENSE). Copyright © 2026 MasiliaLabs.
