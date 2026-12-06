<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Rest\Visitor;

use Ibexa\Contracts\Rest\Output\Generator;
use Ibexa\Contracts\Rest\Output\ValueObjectVisitor;
use Ibexa\Contracts\Rest\Output\Visitor;
use Masilia\Contracts\IbexaTaxonomies\Value\TaxonomyEntry;

/** A taxonomy entry as REST output. @internal */
final class TaxonomyEntryVisitor extends ValueObjectVisitor
{
    public const string ROUTE = 'masilia.rest.taxonomies.entry';

    public function visit(Visitor $visitor, Generator $generator, mixed $data): void
    {
        \assert($data instanceof TaxonomyEntry);
        $generator->startObjectElement('TaxonomyEntry');
        $visitor->setHeader('Content-Type', $generator->getMediaType('TaxonomyEntry'));
        $visitor->setHeader('Accept-Patch', false);
        $this->visitEntry($generator, $data);
        $generator->endObjectElement('TaxonomyEntry');
    }

    public function visitEntry(Generator $generator, TaxonomyEntry $entry): void
    {
        $generator->startAttribute('href', $this->router->generate(self::ROUTE, ['id' => $entry->id]));
        $generator->endAttribute('href');

        $generator->startValueElement('id', (string) $entry->id);
        $generator->endValueElement('id');
        $generator->startValueElement('identifier', $entry->identifier);
        $generator->endValueElement('identifier');
        $generator->startValueElement('taxonomy', $entry->taxonomy);
        $generator->endValueElement('taxonomy');
        $generator->startValueElement('mainLanguageCode', $entry->mainLanguageCode);
        $generator->endValueElement('mainLanguageCode');
        $generator->startValueElement('level', (string) $entry->level);
        $generator->endValueElement('level');

        $generator->startHashElement('names');
        $generator->startList('value');
        foreach ($entry->names as $language => $name) {
            $generator->startValueElement('value', $name, ['languageCode' => $language]);
            $generator->endValueElement('value');
        }
        $generator->endList('value');
        $generator->endHashElement('names');

        if ($entry->parentId !== null) {
            $generator->startObjectElement('Parent', 'TaxonomyEntry');
            $generator->startAttribute('href', $this->router->generate(self::ROUTE, ['id' => $entry->parentId]));
            $generator->endAttribute('href');
            $generator->endObjectElement('Parent');
        }

        if ($entry->descriptions !== []) {
            $generator->startHashElement('descriptions');
            $generator->startList('value');
            foreach ($entry->descriptions as $language => $description) {
                $generator->startValueElement('value', $description, ['languageCode' => $language]);
                $generator->endValueElement('value');
            }
            $generator->endList('value');
            $generator->endHashElement('descriptions');
        }
        if ($entry->imageContentId !== null) {
            $generator->startValueElement('imageContentId', (string) $entry->imageContentId);
            $generator->endValueElement('imageContentId');
        }

        foreach (['icon' => $entry->icon, 'color' => $entry->color, 'remoteId' => $entry->remoteId] as $name => $value) {
            if ($value !== null) {
                $generator->startValueElement($name, $value);
                $generator->endValueElement($name);
            }
        }
    }
}
