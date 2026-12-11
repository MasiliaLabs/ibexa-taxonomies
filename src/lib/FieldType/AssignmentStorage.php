<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\FieldType;

use Ibexa\Contracts\Core\FieldType\GatewayBasedStorage;
use Ibexa\Contracts\Core\Persistence\Content\Field;
use Ibexa\Contracts\Core\Persistence\Content\VersionInfo;
use Masilia\IbexaTaxonomies\Persistence\AssignmentGateway;

/**
 * Stores the entry ids of a field in masilia_taxonomy_assignments, one version at a time (like the keywords of Ibexa).
 *
 * @internal
 *
 * @extends GatewayBasedStorage<AssignmentGateway>
 */
final class AssignmentStorage extends GatewayBasedStorage
{
    public function __construct(private readonly AssignmentGateway $assignments)
    {
        parent::__construct($assignments);
    }

    public function storeFieldData(VersionInfo $versionInfo, Field $field): bool
    {
        $ids = \is_array($field->value->externalData) ? array_values(array_map(intval(...), $field->value->externalData)) : [];
        if ($ids === []) {
            $this->assignments->delete($field->id, $versionInfo->versionNo);

            return false;
        }
        $this->assignments->replace($versionInfo->contentInfo->id, $versionInfo->versionNo, $field->id, $ids);

        // Nothing of the field row itself changed.
        return false;
    }

    public function getFieldData(VersionInfo $versionInfo, Field $field): void
    {
        $field->value->externalData = $this->assignments->findEntryIds($field->id, $versionInfo->versionNo);
    }

    /** @param array<mixed> $fieldIds */
    public function deleteFieldData(VersionInfo $versionInfo, array $fieldIds): bool
    {
        foreach ($fieldIds as $fieldId) {
            $this->assignments->delete((int) $fieldId, $versionInfo->versionNo);
        }

        return true;
    }

    public function hasFieldData(): bool
    {
        return true;
    }
}
