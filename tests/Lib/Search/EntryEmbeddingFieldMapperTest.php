<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Lib\Search;

use Ibexa\Contracts\Core\Persistence\Content;
use Ibexa\Contracts\Core\Persistence\Content\ContentInfo;
use Ibexa\Contracts\Core\Persistence\Content\Field;
use Ibexa\Contracts\Core\Persistence\Content\FieldValue;
use Ibexa\Contracts\Core\Persistence\Content\Type;
use Ibexa\Contracts\Core\Persistence\Content\Type\FieldDefinition;
use Ibexa\Contracts\Core\Persistence\Content\Type\Handler as ContentTypeHandler;
use Ibexa\Contracts\Core\Persistence\Content\VersionInfo;
use Ibexa\Contracts\Core\Search\Embedding\EmbeddingConfigurationInterface;
use Ibexa\Contracts\Core\Search\Embedding\EmbeddingProviderInterface;
use Ibexa\Contracts\Core\Search\Embedding\EmbeddingProviderResolverInterface;
use Ibexa\Contracts\Core\Search\FieldType\EmbeddingFieldFactory;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Masilia\IbexaTaxonomies\Search\Solr\EntryEmbeddingFieldMapper;
use Masilia\IbexaTaxonomies\Tests\Lib\ConfigurationFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Throwable;

final class EntryEmbeddingFieldMapperTest extends TestCase
{
    /** @var list<array{string, ?string}> the calls of the provider: text and model */
    private array $calls = [];

    private function content(string $typeIdentifier, int $typeId, array $fields): Content
    {
        $content = new Content();
        $content->versionInfo = new VersionInfo(['contentInfo' => new ContentInfo(['id' => 7, 'contentTypeId' => $typeId])]);
        $content->fields = array_map(static fn (array $f): Field => new Field(['fieldDefinitionId' => $f[0], 'languageCode' => $f[1], 'value' => new FieldValue(['data' => $f[2]])]), $fields);

        return $content;
    }

    private function mapper(bool $on = true, ?Throwable $failure = null, ?LoggerInterface $logger = null): EntryEmbeddingFieldMapper
    {
        $types = $this->createStub(ContentTypeHandler::class);
        $types->method('load')->willReturnCallback(static fn (int $id): Type => new Type([
            'identifier' => $id === 1 ? 'taxonomy_entry_tags' : 'article',
            'fieldDefinitions' => [new FieldDefinition(['id' => 10, 'identifier' => 'name']), new FieldDefinition(['id' => 11, 'identifier' => 'identifier']), new FieldDefinition(['id' => 12, 'identifier' => 'description'])],
        ]));

        $provider = $this->createStub(EmbeddingProviderInterface::class);
        $provider->method('getEmbedding')->willReturnCallback(function (string $text, ?string $model = null) use ($failure): array {
            $this->calls[] = [$text, $model];
            if ($failure !== null) {
                throw $failure;
            }

            return [0.5, 0.25];
        });
        $providers = $this->createStub(EmbeddingProviderResolverInterface::class);
        $providers->method('resolve')->willReturn($provider);

        $models = $this->createStub(EmbeddingConfigurationInterface::class);
        $models->method('getDefaultModel')->willReturn(['name' => 'm1', 'dimensions' => 2, 'field_suffix' => '2_dv', 'embedding_provider' => 'masilia_ai']);
        $models->method('getDefaultModelFieldSuffix')->willReturn('2_dv');

        $config = $this->createStub(ConfigResolverInterface::class);
        $config->method('getParameter')->willReturn($on);

        return new EntryEmbeddingFieldMapper(ConfigurationFactory::tags(), $types, $providers, $models, new EmbeddingFieldFactory($models), $config, new ArrayAdapter(), $logger ?? $this->createStub(LoggerInterface::class));
    }

    public function testAnEntryGetsTheVectorOfItsNamesAndDescriptionsInEveryLanguage(): void
    {
        $entry = $this->content('tags', 1, [[10, 'fre-FR', 'Énergie'], [10, 'eng-GB', 'Energy'], [11, 'eng-GB', 'energy'], [12, 'eng-GB', 'Power and fuels']]);
        $mapper = $this->mapper();

        self::assertTrue($mapper->accept($entry));
        $fields = $mapper->mapFields($entry);

        self::assertCount(1, $fields);
        self::assertSame(EntryEmbeddingFieldMapper::FIELD, $fields[0]->getName());
        self::assertSame([0.5, 0.25], $fields[0]->getValue());
        self::assertSame('ibexa_dense_vector_2_dv', $fields[0]->getType()->getType());
        // names by language code, then descriptions; the identifier is not part of the meaning
        self::assertSame([["Energy\nÉnergie\nPower and fuels", 'm1']], $this->calls);
    }

    public function testNothingForOtherContentsOrWhenTheSettingIsOff(): void
    {
        self::assertFalse($this->mapper()->accept($this->content('article', 2, [])));
        self::assertFalse($this->mapper(false)->accept($this->content('tags', 1, [[10, 'eng-GB', 'Energy']])));
    }

    public function testTheSameTextIsEmbeddedOnlyOnce(): void
    {
        $entry = $this->content('tags', 1, [[10, 'eng-GB', 'Energy']]);
        $mapper = $this->mapper();
        $mapper->mapFields($entry);
        $mapper->mapFields($entry);

        self::assertCount(1, $this->calls);
    }

    public function testAnEntryWithoutTextHasNoVector(): void
    {
        self::assertSame([], $this->mapper()->mapFields($this->content('tags', 1, [[11, 'eng-GB', 'only-identifier']])));
        self::assertSame([], $this->calls);
    }

    public function testAFailingEmbeddingLeavesTheEntryWithoutAVectorAndLogsIt(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');

        self::assertSame([], $this->mapper(true, new RuntimeException('down'), $logger)->mapFields($this->content('tags', 1, [[10, 'eng-GB', 'Energy']])));
    }
}
