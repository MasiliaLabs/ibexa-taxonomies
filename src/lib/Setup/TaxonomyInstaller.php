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
use Masilia\Contracts\IbexaTaxonomies\TaxonomyConfigurationInterface;

/**
 * Sets up what a taxonomy needs in the repository, whatever is already there being left as it is: the content type group and the section
 * of the entries, the content type of an entry (name, identifier, description, image; a container; sorted by priority), the folder that
 * holds the entries (outside every site, sorted by priority) and the role that lets the visitors read the section. The same steps as the
 * migrations 300 and 301 of the host, for a taxonomy added later. It does not touch the configuration of the bundle: the command prints
 * the lines to add.
 *
 * @internal
 */
final class TaxonomyInstaller
{
    public const string GROUP = 'Taxonomy';

    public const string SECTION = 'taxonomies';

    public const string ROLE = 'Taxonomies public read';

    /** The user the role is given to (Anonymous). */
    private const int ANONYMOUS_USER = 10;

    /** What a step found or did. */
    public const string EXISTS = 'exists';

    public const string CREATED = 'created';

    public const string WOULD_CREATE = 'would create';

    public function __construct(
        private readonly TaxonomyConfigurationInterface $configuration,
        private readonly ContentTypeService $contentTypeService,
        private readonly ContentService $contentService,
        private readonly LocationService $locationService,
        private readonly SectionService $sectionService,
        private readonly RoleService $roleService,
        private readonly UserService $userService,
        private readonly LanguageService $languageService,
        private readonly Repository $repository,
    ) {
    }

    /** Whether the name can be a taxonomy: lower case letters, digits and underscores, from a letter, short enough for the identifiers built from it. */
    public static function isValidName(string $taxonomy): bool
    {
        return preg_match('/^[a-z][a-z0-9_]{0,34}$/', $taxonomy) === 1;
    }

    /**
     * @return array<string, string> the steps, in order, each "exists", "created" or (a dry run) "would create"
     *
     * @throws \InvalidArgumentException when the name cannot be a taxonomy
     */
    public function install(string $taxonomy, string $label, bool $dryRun): array
    {
        if (!self::isValidName($taxonomy)) {
            throw new \InvalidArgumentException(sprintf('"%s" cannot be the name of a taxonomy: lower case letters, digits and underscores, from a letter, 35 characters at most.', $taxonomy));
        }

        return $this->repository->sudo(fn (): array => $this->steps($taxonomy, $label, $dryRun));
    }

    /** @return array<string, string> */
    private function steps(string $taxonomy, string $label, bool $dryRun): array
    {
        $type = $this->configuration->hasTaxonomy($taxonomy) ? $this->configuration->getContentType($taxonomy) : 'taxonomy_entry_'.$taxonomy;
        $remoteId = $this->configuration->hasTaxonomy($taxonomy) ? $this->configuration->getParentLocationRemoteId($taxonomy) : 'taxonomy_'.$taxonomy.'_folder';
        $language = $this->languageService->getDefaultLanguageCode();

        $steps = [];
        $steps['content type group "'.self::GROUP.'"'] = $this->group($dryRun);
        $sectionId = null;
        $steps['section "'.self::SECTION.'"'] = $this->section($dryRun, $sectionId);
        $steps['content type "'.$type.'"'] = $this->contentType($type, $label, $language, $dryRun);
        $steps['folder "'.$remoteId.'"'] = $this->folder($remoteId, $label, $language, $sectionId, $dryRun);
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

    private function contentType(string $identifier, string $label, string $language, bool $dryRun): string
    {
        try {
            $this->contentTypeService->loadContentTypeByIdentifier($identifier);

            return self::EXISTS;
        } catch (NotFoundException) {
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
            ['identifier', 'ibexa_string', 'Identifier', 'Unique in the taxonomy; used in addresses and migrations', true, false, true],
            ['description', 'ibexa_text', 'Description', null, false, true, true],
            ['image', 'ibexa_image_asset', 'Image', null, false, false, false],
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
            if ($fieldType === 'ibexa_string') {
                $definition->validatorConfiguration = ['StringLengthValidator' => ['maxStringLength' => $field === 'name' ? 255 : 190, 'minStringLength' => false]];
            }
            $struct->addFieldDefinition($definition);
        }

        $draft = $this->contentTypeService->createContentType($struct, [$this->contentTypeService->loadContentTypeGroupByIdentifier(self::GROUP)]);
        $this->contentTypeService->publishContentTypeDraft($draft);

        return self::CREATED;
    }

    private function folder(string $remoteId, string $label, string $language, ?int $sectionId, bool $dryRun): string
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
        // Under the root of the tree (outside every site), its entries in the order of their priority.
        $location = $this->locationService->newLocationCreateStruct(1);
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
