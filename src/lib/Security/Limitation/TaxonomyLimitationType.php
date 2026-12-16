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
use Masilia\IbexaTaxonomies\Security\TaxonomyTarget;

/**
 * Restricts a policy of the module masilia_taxonomy to some taxonomies, or to some sites (scopes) of a taxonomy: the values are `tags`
 * (every site) or `tags:mattcch_group` (one site). The object checked carries a `taxonomy` and a `scope` property: an entry, a create
 * struct or a TaxonomyTarget.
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
        foreach ($limitationValue->limitationValues as $key => $value) {
            [$name, $scope] = self::split((string) $value);
            if (!\in_array($name, $known, true)) {
                $errors[] = new ValidationError("limitationValues[%key%] => '%value%' is not a configured taxonomy", null, ['%value%' => $value, '%key%' => $key]);
            } elseif ($scope !== null && !\in_array($scope, $this->configuration->getScopes($name), true)) {
                $errors[] = new ValidationError("limitationValues[%key%] => '%value%' is not a site of this taxonomy", null, ['%value%' => $value, '%key%' => $key]);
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

        $scope = property_exists($object, 'scope') && \is_string($object->scope) ? $object->scope : null;
        // The taxonomy as a whole (no scope asked): a role limited to some sites of it can see it.
        $asksTheWhole = $object instanceof TaxonomyTarget && $scope === null;
        foreach ($value->limitationValues as $limited) {
            [$name, $limitedScope] = self::split((string) $limited);
            if ($name !== $object->taxonomy) {
                continue;
            }
            if ($limitedScope === null || $limitedScope === $scope || $asksTheWhole) {
                return Type::ACCESS_GRANTED;
            }
        }

        return Type::ACCESS_DENIED;
    }

    /**
     * @return array{string, ?string} the taxonomy and the scope of a value (`tags`, `tags:mattcch_group`)
     */
    public static function split(string $value): array
    {
        $parts = explode(':', $value, 2);

        return [$parts[0], $parts[1] ?? null];
    }

    public function getCriterion(APILimitationValue $value, UserReference $currentUser): CriterionInterface
    {
        throw new NotImplementedException(__METHOD__);
    }

    /** @return array<string, string> the taxonomies, and the sites of the ones that have entries per site, that a limitation can name */
    public function valueSchema(): array
    {
        $values = [];
        foreach ($this->configuration->getTaxonomies() as $name) {
            $values[$name] = $name;
            foreach ($this->configuration->getScopes($name) as $scope) {
                $values[$name.':'.$scope] = $name.':'.$scope;
            }
        }

        return $values;
    }
}
