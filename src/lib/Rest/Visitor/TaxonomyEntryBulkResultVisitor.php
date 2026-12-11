<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Rest\Visitor;

use Ibexa\Contracts\Rest\Output\Generator;
use Ibexa\Contracts\Rest\Output\ValueObjectVisitor;
use Ibexa\Contracts\Rest\Output\Visitor;
use Masilia\IbexaTaxonomies\Rest\Values\TaxonomyEntryBulkResult;

/** The result of a call on several entries or contents as REST output. @internal */
final class TaxonomyEntryBulkResultVisitor extends ValueObjectVisitor
{
    public function visit(Visitor $visitor, Generator $generator, mixed $data): void
    {
        \assert($data instanceof TaxonomyEntryBulkResult);
        $generator->startObjectElement('TaxonomyEntryBulkResult');
        $visitor->setHeader('Content-Type', $generator->getMediaType('TaxonomyEntryBulkResult'));
        $visitor->setHeader('Accept-Patch', false);

        $generator->startList('done');
        foreach ($data->done as $id) {
            $generator->startValueElement('id', (string) $id);
            $generator->endValueElement('id');
        }
        $generator->endList('done');

        $generator->startList('skipped');
        foreach ($data->skipped as $id => $reason) {
            $generator->startValueElement('reason', $reason, ['id' => (string) $id]);
            $generator->endValueElement('reason');
        }
        $generator->endList('skipped');

        $generator->endObjectElement('TaxonomyEntryBulkResult');
    }
}
