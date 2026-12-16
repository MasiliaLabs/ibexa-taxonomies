<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Setup;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\LanguageService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\RoleService;
use Ibexa\Contracts\Core\Repository\SectionService;
use Ibexa\Contracts\Core\Repository\UserService;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\Contracts\Core\Repository\Values\User\Limitation\SectionLimitation;
use InvalidArgumentException;
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;
use Masilia\IbexaTaxonomies\FieldType\EntryMarkerType;

/**
 * Sets up what a taxonomy needs in the repository, whatever is already there being left as it is: the content type group and the section
 * of the entries, the content type of an entry (name, description, image and the marker field that holds the identifier and that makes it the type of the
 * taxonomy; a container; sorted by priority; a type that exists gets the marker when it lacks it), the folder that
 * holds the entries (outside every site, sorted by priority), the folder of each site (scope) of a taxonomy that has entries per site, and the
 * role that lets the visitors read the section. The same steps as the
 * migrations 300 to 305 of the host, for a taxonomy added later. It does not touch the configuration of the bundle: the taxonomy must be
 * in it first (the setting of the marker field is checked against it).
 *
 * @internal
 */
final readonly class TaxonomyInstaller
{
    public const string GROUP = 'Taxonomy';

    public const string SECTION = 'taxonomies';

    public const string ROLE = 'Taxonomies public read';

    /** The identifier of the marker field in the content type. */
    public const string MARKER_FIELD = 'taxonomy_entry';

    /** The user the role is given to (Anonymous). */
    private const int ANONYMOUS_USER = 10;

    /** What a step found or did. */
    public const string EXISTS = 'exists';

    public const string CREATED = 'created';

    public const string WOULD_CREATE = 'would create';

    public const string ADDED_MARKER = 'added the marker field';

    public const string WOULD_ADD_MARKER = 'would add the marker field';

    public function __construct(
        private TaxonomyConfigurationInterface $configuration,
        private ContentTypeService $contentTypeService,
        private ContentService $contentService,
        private LocationService $locationService,
        private SectionService $sectionService,
        private RoleService $roleService,
        private UserService $userService,
        private LanguageService $languageService,
        private Repository $repository,
    ) {
    }

    /** Whether the name can be a taxonomy: lower case letters, digits and underscores, from a letter, short enough for the identifiers built from it. */
    public static function isValidName(string $taxonomy): bool
    {
        return preg_match('/^[a-z][a-z0-9_]{0,34}$/', $taxonomy) === 1;
    }

    /**
     * @param string|null  $contentType the identifier of the entry content type to create or mark (default: the one that carries the marker for the taxonomy, else `taxonomy_entry_<name>`)
     * @param list<string> $scopes      the sites whose folder to make (default: every scope of the taxonomy in the configuration)
     *
     * @return array<string, string> the steps, in order, each "exists", "created" or (a dry run) "would create"
     *
     * @throws InvalidArgumentException when the name cannot be a taxonomy, or the taxonomy is not in the configuration
     */
    public function install(string $taxonomy, string $label, bool $dryRun, ?string $contentType = null, array $scopes = []): array
    {
        if (!self::isValidName($taxonomy)) {
            throw new InvalidArgumentException(sprintf('"%s" cannot be the name of a taxonomy: lower case letters, digits and underscores, from a letter, 35 characters at most.', $taxonomy));
        }
        if (!$this->configuration->hasTaxonomy($taxonomy)) {
            throw new InvalidArgumentException(sprintf('The taxonomy "%s" is not in the configuration of the bundle: add it first (the marker field of its content type names it).', $taxonomy));
        }

        foreach ($scopes as $scope) {
            if (!\in_array($scope, $this->configuration->getScopes($taxonomy), true)) {
                throw new InvalidArgumentException(sprintf('"%s" is not a site of the taxonomy "%s" in the configuration (scopes: %s).', $scope, $taxonomy, $this->configuration->isScoped($taxonomy) ? implode(', ', $this->configuration->getScopes($taxonomy)) : 'none'));
            }
        }

        return $this->repository->sudo(fn (): array => $this->steps($taxonomy, $label, $dryRun, $contentType, $scopes));
    }

    /**
     * @param list<string> $scopes
     *
     * @return array<string, string>
     */
    private function steps(string $taxonomy, string $label, bool $dryRun, ?string $contentType, array $scopes): array
    {
        // The identifier taxonomy_entry_<name> only names a type that is created: the marker field is what makes it the type of the taxonomy.
        $type = $contentType ?? ($this->configuration->hasEntryType($taxonomy) ? $this->configuration->getContentType($taxonomy) : 'taxonomy_entry_'.$taxonomy);
        $remoteId = $this->configuration->getParentLocationRemoteId($taxonomy);
        $language = $this->languageService->getDefaultLanguageCode();

        $steps = [];
        $steps['content type group "'.self::GROUP.'"'] = $this->group($dryRun);
        $sectionId = null;
        $steps['section "'.self::SECTION.'"'] = $this->section($dryRun, $sectionId);
        $steps['content type "'.$type.'"'] = $this->contentType($type, $taxonomy, $label, $language, $dryRun);
        $steps['folder "'.$remoteId.'"'] = $this->folder($remoteId, $label, $language, $sectionId, $dryRun);
        foreach ($scopes !== [] ? $scopes : $this->configuration->getScopes($taxonomy) as $scope) {
            $scopeRemoteId = $this->configuration->getScopeFolderRemoteId($taxonomy, $scope);
            $steps['folder "'.$scopeRemoteId.'"'] = $this->folder($scopeRemoteId, $scope, $language, $sectionId, $dryRun, $remoteId);
        }
        $steps['role "'.self::ROLE.'"'] = $this->role($sectionId, $dryRun);

        return $steps;
    }

    private function group(bool $dryRun): string
    {
        try {
            $this->contentTypeService->loadContentTypeGroupByIdentifier(self::GROUP);

            return self::EXISTS;
        } catch (NotFoundException) {
        }
        if ($dryRun) {
            return self::WOULD_CREATE;
        }
        $this->contentTypeService->createContentTypeGroup($this->contentTypeService->newContentTypeGroupCreateStruct(self::GROUP));

        return self::CREATED;
    }

    private function section(bool $dryRun, ?int &$sectionId): string
    {
        try {
            $sectionId = $this->sectionService->loadSectionByIdentifier(self::SECTION)->id;

            return self::EXISTS;
        } catch (NotFoundException) {
        }
        if ($dryRun) {
            return self::WOULD_CREATE;
        }
        $struct = $this->sectionService->newSectionCreateStruct();
        $struct->identifier = self::SECTION;
        $struct->name = 'Taxonomies';
        $sectionId = $this->sectionService->createSection($struct)->id;

        return self::CREATED;
    }

    private function contentType(string $identifier, string $taxonomy, string $label, string $language, bool $dryRun): string
    {
        try {
            $existing = $this->contentTypeService->loadContentTypeByIdentifier($identifier);
        } catch (NotFoundException) {
            $existing = null;
        }
        if ($existing !== null) {
            return $this->mark($existing, $taxonomy, $language, $dryRun);
        }
        if ($dryRun) {
            return self::WOULD_CREATE;
        }

        $struct = $this->contentTypeService->newContentTypeCreateStruct($identifier);
        $struct->mainLanguageCode = $language;
        $struct->names = [$language => $label.' entry'];
        $struct->descriptions = [$language => sprintf('An entry of the taxonomy "%s": the fields of an entry are the fields of this type (add or remove them here)', $label)];
        $struct->nameSchema = '<name>';
        $struct->urlAliasSchema = '<name>';
        $struct->isContainer = true;
        $struct->defaultSortField = Location::SORT_FIELD_PRIORITY;
        $struct->defaultSortOrder = Location::SORT_ORDER_ASC;
        $struct->defaultAlwaysAvailable = true;

        $fields = [
            // identifier, field type, name, description, required, translatable, searchable
            ['name', 'ibexa_string', 'Name', null, true, true, true],
            ['description', 'ibexa_text', 'Description', null, false, true, true],
            ['image', 'ibexa_image_asset', 'Image', null, false, false, false],
            [self::MARKER_FIELD, EntryMarkerType::IDENTIFIER, 'Taxonomy entry', 'Makes the contents of this type the entries of the taxonomy and holds the identifier (unique in the taxonomy, used in addresses and migrations) and the parent of the entry', true, false, true],
        ];
        foreach ($fields as $position => [$field, $fieldType, $name, $description, $required, $translatable, $searchable]) {
            $definition = $this->contentTypeService->newFieldDefinitionCreateStruct($field, $fieldType);
            $definition->names = [$language => $name];
            $definition->descriptions = $description === null ? [] : [$language => $description];
            $definition->fieldGroup = 'content';
            $definition->position = ($position + 1) * 10;
            $definition->isTranslatable = $translatable;
            $definition->isRequired = $required;
            $definition->isSearchable = $searchable;
            if ($fieldType === EntryMarkerType::IDENTIFIER) {
                $definition->fieldSettings = ['taxonomy' => $taxonomy];
            }
            if ($fieldType === 'ibexa_string') {
                $definition->validatorConfiguration = ['StringLengthValidator' => ['maxStringLength' => 255, 'minStringLength' => false]];
            }
            $struct->addFieldDefinition($definition);
        }

        $draft = $this->contentTypeService->createContentType($struct, [$this->contentTypeService->loadContentTypeGroupByIdentifier(self::GROUP)]);
        $this->contentTypeService->publishContentTypeDraft($draft);

        return self::CREATED;
    }

    /** A content type that exists: left alone when it carries the marker of the taxonomy, given the marker when it carries none. */
    private function mark(\Ibexa\Contracts\Core\Repository\Values\ContentType\ContentType $type, string $taxonomy, string $language, bool $dryRun): string
    {
        foreach ($type->getFieldDefinitionsOfType(EntryMarkerType::IDENTIFIER) as $marker) {
            $marked = $marker->getFieldSettings()['taxonomy'] ?? null;
            if ($marked === $taxonomy) {
                return self::EXISTS;
            }

            throw new InvalidArgumentException(sprintf('The content type "%s" already holds the entries of the taxonomy "%s".', $type->identifier, \is_string($marked) ? $marked : '?'));
        }
        if ($dryRun) {
            return self::WOULD_ADD_MARKER;
        }

        $definition = $this->contentTypeService->newFieldDefinitionCreateStruct(self::MARKER_FIELD, EntryMarkerType::IDENTIFIER);
        $definition->names = [$language => 'Taxonomy entry'];
        $definition->descriptions = [$language => 'Makes the contents of this type the entries of the taxonomy and holds the identifier (unique in the taxonomy, used in addresses and migrations) and the parent of the entry'];
        $definition->fieldGroup = 'content';
        $definition->position = 500;
        // Not required here: the contents that exist have no identifier in it yet (the migration fills it, then makes it required).
        $definition->isTranslatable = false;
        $definition->isRequired = false;
        $definition->isSearchable = true;
        $definition->fieldSettings = ['taxonomy' => $taxonomy];
        $draft = $this->contentTypeService->createContentTypeDraft($type);
        $this->contentTypeService->addFieldDefinition($draft, $definition);
        $this->contentTypeService->publishContentTypeDraft($draft);

        return self::ADDED_MARKER;
    }

    /** @param string|null $parentRemoteId the folder it goes in (default: the root of the tree, outside every site) */
    private function folder(string $remoteId, string $label, string $language, ?int $sectionId, bool $dryRun, ?string $parentRemoteId = null): string
    {
        try {
            $this->contentService->loadContentByRemoteId($remoteId);

            return self::EXISTS;
        } catch (NotFoundException) {
        }
        if ($dryRun) {
            return self::WOULD_CREATE;
        }

        $struct = $this->contentService->newContentCreateStruct($this->contentTypeService->loadContentTypeByIdentifier('folder'), $language);
        $struct->setField('name', $label);
        $struct->setField('short_name', $label);
        $struct->remoteId = $remoteId;
        $struct->sectionId = $sectionId;
        // Under the root of the tree (outside every site), or in the folder of the taxonomy for a site; its entries in the order of their priority.
        $location = $this->locationService->newLocationCreateStruct($parentRemoteId === null ? 1 : $this->locationService->loadLocationByRemoteId($parentRemoteId)->id);
        $location->remoteId = $remoteId;
        $location->sortField = Location::SORT_FIELD_PRIORITY;
        $location->sortOrder = Location::SORT_ORDER_ASC;
        $draft = $this->contentService->createContent($struct, [$location]);
        $this->contentService->publishVersion($draft->versionInfo);

        return self::CREATED;
    }

    private function role(?int $sectionId, bool $dryRun): string
    {
        try {
            $this->roleService->loadRoleByIdentifier(self::ROLE);

            return self::EXISTS;
        } catch (NotFoundException) {
        }
        if ($dryRun) {
            return self::WOULD_CREATE;
        }

        $struct = $this->roleService->newRoleCreateStruct(self::ROLE);
        $policy = $this->roleService->newPolicyCreateStruct('content', 'read');
        $policy->addLimitation(new SectionLimitation(['limitationValues' => [(string) $sectionId]]));
        $struct->addPolicy($policy);
        $draft = $this->roleService->createRole($struct);
        $this->roleService->publishRoleDraft($draft);
        $this->roleService->assignRoleToUser($this->roleService->loadRoleByIdentifier(self::ROLE), $this->userService->loadUser(self::ANONYMOUS_USER));

        return self::CREATED;
    }
}
