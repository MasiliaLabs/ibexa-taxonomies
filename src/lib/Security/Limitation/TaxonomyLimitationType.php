<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Security\Limitation;

use Ibexa\Contracts\Core\Limitation\Type;
use Ibexa\Contracts\Core\Repository\Exceptions\NotImplementedException;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\CriterionInterface;
use Ibexa\Contracts\Core\Repository\Values\User\Limitation as APILimitationValue;
use Ibexa\Contracts\Core\Repository\Values\User\UserReference;
use Ibexa\Core\Base\Exceptions\InvalidArgumentType;
use Ibexa\Core\FieldType\ValidationError;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;

/**
 * Restricts a policy of the module masilia_taxonomy to some taxonomies. The object checked carries a `taxonomy` property: an entry, a
 * create struct or a TaxonomyTarget.
 *
 * @internal
 */
final readonly class TaxonomyLimitationType implements Type
{
    public function __construct(private TaxonomyConfigurationInterface $configuration)
    {
    }

    public function acceptValue(APILimitationValue $limitationValue): void
    {
        if (!$limitationValue instanceof TaxonomyLimitation) {
            throw new InvalidArgumentType('$limitationValue', TaxonomyLimitation::class, $limitationValue);
        }
        foreach ($limitationValue->limitationValues as $key => $value) {
            if (!\is_string($value)) {
                throw new InvalidArgumentType(sprintf('$limitationValue->limitationValues[%s]', $key), 'string', $value);
            }
        }
    }

    public function validate(APILimitationValue $limitationValue): array
    {
        $known = $this->configuration->getTaxonomies();
        $errors = [];
        foreach ($limitationValue->limitationValues as $key => $name) {
            if (!\in_array($name, $known, true)) {
                $errors[] = new ValidationError("limitationValues[%key%] => '%value%' is not a configured taxonomy", null, ['%value%' => $name, '%key%' => $key]);
            }
        }

        return $errors;
    }

    public function buildValue(array $limitationValues): APILimitationValue
    {
        return new TaxonomyLimitation(['limitationValues' => $limitationValues]);
    }

    public function evaluate(APILimitationValue $value, UserReference $currentUser, object $object, ?array $targets = null): ?bool
    {
        if (!$value instanceof TaxonomyLimitation) {
            throw new InvalidArgumentType('$value', TaxonomyLimitation::class, $value);
        }
        if (!property_exists($object, 'taxonomy') || !\is_string($object->taxonomy)) {
            return Type::ACCESS_ABSTAIN;
        }

        return \in_array($object->taxonomy, $value->limitationValues, true) ? Type::ACCESS_GRANTED : Type::ACCESS_DENIED;
    }

    public function getCriterion(APILimitationValue $value, UserReference $currentUser): CriterionInterface
    {
        throw new NotImplementedException(__METHOD__);
    }

    /** @return array<string, string> the taxonomies that a limitation can name */
    public function valueSchema(): array
    {
        return array_combine($this->configuration->getTaxonomies(), $this->configuration->getTaxonomies());
    }
}
