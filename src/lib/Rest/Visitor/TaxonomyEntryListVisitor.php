<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Rest\Visitor;

use Ibexa\Contracts\Rest\Output\Generator;
use Ibexa\Contracts\Rest\Output\ValueObjectVisitor;
use Ibexa\Contracts\Rest\Output\Visitor;
use Masilia\IbexaTaxonomies\Rest\Values\TaxonomyEntryList;

/** The entries of a taxonomy as REST output. @internal */
final class TaxonomyEntryListVisitor extends ValueObjectVisitor
{
    public const string ROUTE = 'masilia.rest.taxonomies.list';

    public function visit(Visitor $visitor, Generator $generator, mixed $data): void
    {
        \assert($data instanceof TaxonomyEntryList);
        $generator->startObjectElement('TaxonomyEntryList');
        $visitor->setHeader('Content-Type', $generator->getMediaType('TaxonomyEntryList'));
        $visitor->setHeader('Accept-Patch', false);

        $generator->startAttribute('href', $this->router->generate($data->route, $data->routeParameters));
        $generator->endAttribute('href');

        if ($data->total !== null) {
            $generator->startValueElement('count', (string) $data->total);
            $generator->endValueElement('count');
        }

        $generator->startList('TaxonomyEntry');
        foreach ($data->entries as $entry) {
            $visitor->visitValueObject($entry);
        }
        $generator->endList('TaxonomyEntry');

        $generator->endObjectElement('TaxonomyEntryList');
    }
}
