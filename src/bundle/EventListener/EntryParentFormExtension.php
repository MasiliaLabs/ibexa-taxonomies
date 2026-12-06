<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaTaxonomies\EventListener;

use Ibexa\ContentForms\Form\Type\Content\ContentEditType;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;

/**
 * Lets the create form of an entry content start with the parent the tree page asked for.
 *
 * @internal
 */
final class EntryParentFormExtension extends AbstractTypeExtension
{
    public function __construct(private readonly EntryFormSubscriber $subscriber)
    {
    }

    public static function getExtendedTypes(): iterable
    {
        return [ContentEditType::class];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addEventListener(FormEvents::PRE_SET_DATA, $this->subscriber->prefillParent(...));
    }
}
