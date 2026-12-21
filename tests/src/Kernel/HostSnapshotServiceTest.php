<?php

namespace Drupal\Tests\wmcontent\Kernel;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\node\Entity\NodeType;
use Drupal\user\UserInterface;
use Drupal\wmcontent\Access\WmContentContainerSnapshotCopyAccessCheck;
use Drupal\wmcontent\Entity\SnapshotLog;
use Drupal\wmcontent\Service\Snapshot\HostSnapshotService;
use Drupal\wmcontent\WmContentManagerInterface;

/**
 * @coversDefaultClass \Drupal\wmcontent\Service\Snapshot\HostSnapshotService
 */
class HostSnapshotServiceTest extends WmContentTestBase
{
    protected const SKIPPED_BUNDLE = 'skipped_bundle';

    protected static $modules = [
        'language',
        'node',
        'options',
        'system',
        'user',
        'wmcontent',
        'wmcontent_snapshot_test',
    ];

    /** @var HostSnapshotService */
    protected $hostSnapshotService;
    /** @var WmContentManagerInterface */
    protected $manager;
    /** @var UserInterface */
    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installEntitySchema('wmcontent_snapshot');
        $this->installEntitySchema('wmcontent_snapshot_log');
        $this->installConfig(['language']);
        ConfigurableLanguage::createFromLangcode('fr')->save();

        // A content block type without a snapshot builder.
        NodeType::create(['type' => self::SKIPPED_BUNDLE, 'name' => 'Skipped'])->save();
        $this->contentContainer->set('child_bundles', [
            self::CHILD_BUNDLE => self::CHILD_BUNDLE,
            self::SKIPPED_BUNDLE => self::SKIPPED_BUNDLE,
        ]);
        $this->contentContainer->set('snapshots_enabled', true);
        $this->contentContainer->save();

        $this->hostSnapshotService = $this->container->get('wmcontent.snapshot.host');
        $this->manager = $this->container->get('wmcontent.manager');
        $this->user = $this->entityTypeManager->getStorage('user')->load($this->container->get('current_user')->id());
    }

    /**
     * @covers ::getTranslationsWithContent
     */
    public function testGetTranslationsWithContent(): void
    {
        $host = $this->createTranslatedHost();
        $this->createBlock($host, 'One');
        $this->createBlock($host, 'Two');

        self::assertSame(['en' => 2], $this->hostSnapshotService->getTranslationsWithContent($host, $this->contentContainer));
        self::assertSame(
            ['en' => 2],
            $this->hostSnapshotService->getTranslationsWithContent($host->getTranslation('fr'), $this->contentContainer),
            'The result does not depend on the translation that is passed.'
        );

        $this->createBlock($host->getTranslation('fr'), 'Un');
        self::assertSame(['en' => 2, 'fr' => 1], $this->hostSnapshotService->getTranslationsWithContent($host, $this->contentContainer));
    }

    /**
     * @covers ::createSnapshotFromHost
     * @covers ::getBlocksWithoutBuilder
     */
    public function testCreateSnapshotFromHostLeavesOutBlocksWithoutBuilder(): void
    {
        $host = $this->createTranslatedHost();
        $this->createBlock($host, 'One');
        $skipped = $this->createBlock($host, 'Not copied', self::SKIPPED_BUNDLE);
        $this->createBlock($host, 'Two');

        $snapshot = $this->hostSnapshotService->createSnapshotFromHost($host, $this->contentContainer, $this->user, 'Copy');

        self::assertTrue($snapshot->isNew());
        self::assertSame('en', $snapshot->getSourceLangcode());
        self::assertSame(['One', 'Two'], array_column(array_column($snapshot->getBlob(), 'data'), 'title'));
        self::assertSame(
            [(int) $skipped->id()],
            array_map('intval', array_keys($this->hostSnapshotService->getBlocksWithoutBuilder($host, $this->contentContainer)))
        );
    }

    /**
     * @covers ::restore
     */
    public function testRestoreReplacesExistingBlocks(): void
    {
        $host = $this->createTranslatedHost();
        $this->createBlock($host, 'One');
        $this->createBlock($host, 'Two');
        $target = $host->getTranslation('fr');
        $this->createBlock($target, 'Ancien');

        $this->copy($host, $target, false);

        self::assertSame(['One', 'Two'], $this->getTitles($target));
        self::assertSame(['One', 'Two'], $this->getTitles($host), 'The source is unchanged.');
        foreach ($this->getContent($target) as $block) {
            self::assertSame('fr', $block->language()->getId());
        }
    }

    /**
     * @covers ::restore
     */
    public function testRestoreKeepsExistingBlocks(): void
    {
        $host = $this->createTranslatedHost();
        $this->createBlock($host, 'One');
        $this->createBlock($host, 'Two');
        $target = $host->getTranslation('fr');
        $this->createBlock($target, 'Ancien');

        $this->copy($host, $target, true);

        self::assertSame(['Ancien', 'One', 'Two'], $this->getTitles($target));
    }

    /**
     * @covers ::restore
     */
    public function testRestoreLogs(): void
    {
        $host = $this->createTranslatedHost();
        $this->createBlock($host, 'One');

        $snapshot = $this->copy($host, $host->getTranslation('fr'), false, 'Copied for the French page');

        $logs = $this->entityTypeManager->getStorage('wmcontent_snapshot_log')->loadMultiple();
        self::assertCount(1, $logs);
        /** @var SnapshotLog $log */
        $log = reset($logs);
        self::assertSame('Copied for the French page', $log->get('comment')->value);
        self::assertEquals($snapshot->id(), $log->get('snapshot')->value);
        self::assertEquals($host->id(), $log->get('source_entity_id')->value);
    }

    /**
     * @covers \Drupal\wmcontent\Access\WmContentContainerSnapshotCopyAccessCheck::access
     * @covers \Drupal\wmcontent\Entity\WmContentContainer::hasSnapshotCopyFromPageEnabled
     */
    public function testCopyAccess(): void
    {
        $accessCheck = new WmContentContainerSnapshotCopyAccessCheck();
        $routeMatch = $this->container->get('current_route_match');

        self::assertFalse($accessCheck->access($routeMatch, $this->contentContainer)->isAllowed());

        $this->contentContainer->set('snapshot_copy_from_page_enabled', true);
        self::assertTrue($accessCheck->access($routeMatch, $this->contentContainer)->isAllowed());

        $this->contentContainer->set('snapshots_enabled', false);
        self::assertFalse(
            $accessCheck->access($routeMatch, $this->contentContainer)->isAllowed(),
            'Copying needs snapshots to be enabled.'
        );
    }

    protected function copy(ContentEntityInterface $source, ContentEntityInterface $target, bool $keepExisting, string $reason = '')
    {
        $snapshot = $this->hostSnapshotService->createSnapshotFromHost($source, $this->contentContainer, $this->user, 'Copy');
        $snapshot->setHost($target);
        $snapshot->save();

        // Restoring targets the current content language, as on the content
        // blocks overview of the target translation.
        $this->setContentLanguage($target->language()->getId());
        $this->hostSnapshotService->restore($snapshot, $this->contentContainer, $target, $keepExisting, $reason, $this->user);

        return $snapshot;
    }

    protected function createTranslatedHost(): ContentEntityInterface
    {
        $host = $this->createHost();
        $host->addTranslation('fr', ['title' => 'Foo FR'])->save();

        return $host;
    }

    protected function createBlock(ContentEntityInterface $host, string $title, string $bundle = self::CHILD_BUNDLE): ContentEntityInterface
    {
        $weight = count($this->getContent($host));
        $block = $this->entityTypeManager->getStorage('node')->create([
            'type' => $bundle,
            'title' => $title,
            'langcode' => $host->language()->getId(),
            'wmcontent_parent' => $host->id(),
            'wmcontent_parent_type' => $host->getEntityTypeId(),
            'wmcontent_container' => $this->contentContainer->id(),
            'wmcontent_weight' => $weight + 1,
        ]);
        $block->save();
        $this->resetContentCache($host);

        return $block;
    }

    /** @return EntityInterface[] */
    protected function getContent(ContentEntityInterface $host): array
    {
        $this->resetContentCache($host);

        return $this->manager->getContent($host, $this->contentContainer->id());
    }

    /** @return string[] */
    protected function getTitles(ContentEntityInterface $host): array
    {
        return array_values(array_map(
            static fn (EntityInterface $block) => (string) $block->label(),
            $this->getContent($host)
        ));
    }

    /**
     * Saving a content block saves its host only once per request, and a test
     * is a single request: clear the cached list of blocks of the host.
     */
    protected function resetContentCache(ContentEntityInterface $host): void
    {
        Cache::invalidateTags($host->getCacheTags());
    }

    protected function setContentLanguage(string $langcode): void
    {
        $this->config('system.site')->set('default_langcode', $langcode)->save();
        $this->container->get('language.default')->set(ConfigurableLanguage::load($langcode));
        $this->container->get('language_manager')->reset();
    }
}
