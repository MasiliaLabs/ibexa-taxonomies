<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Security\Limitation;

use Ibexa\AdminUi\Limitation\LimitationValueMapperInterface;
use Ibexa\AdminUi\Limitation\Mapper\MultipleSelectionBasedMapper;
use Ibexa\Contracts\Core\Repository\Values\User\Limitation;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;

/**
 * The Taxonomy limitation in the role editor: a multiple choice of the configured taxonomies, shown with their label.
 *
 * @internal
 */
final class TaxonomyLimitationMapper extends MultipleSelectionBasedMapper implements LimitationValueMapperInterface
{
    public function __construct(private readonly TaxonomyConfigurationInterface $configuration)
    {
    }

    /** @return array<string, string> the label of each taxonomy, by name */
    protected function getSelectionChoices(): array
    {
        $choices = [];
        foreach ($this->configuration->getTaxonomies() as $name) {
            $choices[$name] = $this->configuration->getLabel($name);
            foreach ($this->configuration->getScopes($name) as $scope) {
                $choices[$name.':'.$scope] = $this->configuration->getLabel($name).' › '.$scope;
            }
        }

        return $choices;
    }

    public function mapLimitationValue(Limitation $limitation): array
    {
        $choices = $this->getSelectionChoices();

        return array_values(array_filter(
            array_map(static fn (string $value): ?string => $choices[$value] ?? null, $limitation->limitationValues),
            static fn (?string $label): bool => $label !== null,
        ));
    }
}
