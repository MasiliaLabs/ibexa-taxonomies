<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Rest\Visitor;

use Ibexa\Contracts\Rest\Output\Generator;
use Ibexa\Contracts\Rest\Output\ValueObjectVisitor;
use Ibexa\Contracts\Rest\Output\Visitor;
use Masilia\IbexaTaxonomies\Rest\Values\CreatedTaxonomyEntry;

/** A new taxonomy entry: its location and 201. @internal */
final class CreatedTaxonomyEntryVisitor extends ValueObjectVisitor
{
    public function visit(Visitor $visitor, Generator $generator, mixed $data): void
    {
        \assert($data instanceof CreatedTaxonomyEntry);
        $visitor->visitValueObject($data->entry);
        $visitor->setHeader('Location', $this->router->generate(TaxonomyEntryVisitor::ROUTE, ['id' => $data->entry->id]));
        $visitor->setStatus(201);
    }
}
