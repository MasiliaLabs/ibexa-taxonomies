<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Form;

use Ibexa\ContentForms\Form\Type\FieldType\ImageAssetFieldType;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;

/**
 * An image asset field with no image is posted as destinationContentId "0" (the form draws a null value as 0, and the script of the
 * field only empties it when an image is removed). The field type then loads the content 0 and the whole form fails with "Could not
 * find 'Content' with identifier 'array ( 'id' => 0 …". "0" is read here as "no image", so the field can be optional (the image of an
 * entry is).
 *
 * @internal
 */
final class ImageAssetEmptyExtension extends AbstractTypeExtension
{
    public static function getExtendedTypes(): iterable
    {
        return [ImageAssetFieldType::class];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->get('destinationContentId')->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            if ($event->getData() === '0' || $event->getData() === 0) {
                $event->setData('');
            }
        });
    }
}
