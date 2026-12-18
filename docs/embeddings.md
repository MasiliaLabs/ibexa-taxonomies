# Embeddings (suggestions)

The details behind the [README](../README.md). See also [Configuration](configuration.md).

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
