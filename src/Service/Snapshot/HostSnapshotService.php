<?php

namespace Drupal\wmcontent\Service\Snapshot;

use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\TypedData\TranslatableInterface;
use Drupal\user\UserInterface;
use Drupal\wmcontent\Entity\Snapshot;
use Drupal\wmcontent\Entity\SnapshotLog;
use Drupal\wmcontent\WmContentContainerInterface;
use Drupal\wmcontent\WmContentManagerInterface;

/**
 * Snapshot operations on the content blocks of a host entity.
 */
class HostSnapshotService
{
    /** @var \Drupal\wmcontent\Service\Snapshot\SnapshotService */
    protected $snapshotService;
    /** @var \Drupal\wmcontent\WmContentManagerInterface */
    protected $contentManager;
    /** @var \Drupal\Core\Database\Connection */
    protected $database;

    public function __construct(
        SnapshotService $snapshotService,
        WmContentManagerInterface $contentManager,
        Connection $database
    ) {
        $this->snapshotService = $snapshotService;
        $this->contentManager = $contentManager;
        $this->database = $database;
    }

    /**
     * The translations of a host that have content blocks in a container.
     *
     * @return int[]
     *   The number of content blocks, keyed by langcode.
     */
    public function getTranslationsWithContent(EntityInterface $host, WmContentContainerInterface $container): array
    {
        $translations = [$host->language()->getId() => $host];

        if ($host instanceof TranslatableInterface) {
            foreach (array_keys($host->getTranslationLanguages()) as $langcode) {
                $translations[$langcode] = $host->getTranslation($langcode);
            }
        }

        $counts = [];
        foreach ($translations as $langcode => $translation) {
            $count = count($this->contentManager->getContent($translation, $container->id()));
            if ($count > 0) {
                $counts[$langcode] = $count;
            }
        }

        return $counts;
    }

    /**
     * The content blocks of a host translation that have no snapshot builder.
     *
     * These are left out of a snapshot of the host.
     *
     * @return \Drupal\Core\Entity\EntityInterface[]
     */
    public function getBlocksWithoutBuilder(EntityInterface $host, WmContentContainerInterface $container): array
    {
        return array_filter(
            $this->contentManager->getContent($host, $container->id()),
            fn (EntityInterface $block) => !$this->snapshotService->isSnapshotable($block)
        );
    }

    /**
     * Create an unsaved snapshot of the content blocks of a host translation.
     *
     * Blocks without a snapshot builder are left out. The snapshot belongs to
     * the source host; call Snapshot::setHost() to attach it to another host.
     */
    public function createSnapshotFromHost(
        EntityInterface $source,
        WmContentContainerInterface $container,
        UserInterface $user,
        string $title,
        string $description = ''
    ): Snapshot {
        $blocks = array_filter(
            $this->contentManager->getContent($source, $container->id()),
            fn (EntityInterface $block) => $this->snapshotService->isSnapshotable($block)
        );

        return $this->snapshotService->createSnapshot(
            array_values($blocks),
            $title,
            $description,
            $user,
            $container,
            $source,
            null
        );
    }

    /**
     * Restore a snapshot onto a host, in the current content language.
     *
     * @return \Drupal\wmcontent\Common\DenormalizationResult[]
     *   The restored content blocks.
     */
    public function restore(
        Snapshot $snapshot,
        WmContentContainerInterface $container,
        EntityInterface $host,
        bool $keepExisting,
        string $reason,
        AccountInterface $account
    ): array {
        $blocks = $this->snapshotService->denormalize($snapshot, $container, $host);

        /** @var \Drupal\Core\Entity\ContentEntityInterface[] $existing */
        $existing = $this->contentManager->getContent($host, $container->id());

        $transaction = $this->database->startTransaction($host->uuid());
        $weight = 0;
        foreach ($existing as $block) {
            if (!$keepExisting) {
                $block->delete();
                continue;
            }
            $blockWeight = (int) $block->get('wmcontent_weight')->value;
            if ($weight < $blockWeight) {
                $weight = $blockWeight;
            }
        }

        foreach ($blocks as $denormalizationResult) {
            /** @var ContentEntityInterface $block */
            $block = $denormalizationResult->getEntity();
            $block->set('wmcontent_weight', ++$weight);
            $block->save();
        }
        unset($transaction);

        SnapshotLog::create([
            'comment' => $reason,
            'user_id' => $account->id(),
            'snapshot' => $snapshot->id(),
            'source_entity_type' => $host->getEntityTypeId(),
            'source_entity_id' => $host->id(),
        ])->save();

        return $blocks;
    }
}
