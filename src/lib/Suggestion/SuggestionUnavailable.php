<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Suggestion;

use RuntimeException;

/**
 * The suggestions cannot be made: no embedding model, the search engine has no vectors, or the call failed.
 *
 * @internal
 */
final class SuggestionUnavailable extends RuntimeException
{
}
