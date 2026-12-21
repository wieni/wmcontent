<?php

namespace Drupal\wmcontent_snapshot_test\SnapshotBuilder;

use Drupal\Core\Entity\EntityInterface;
use Drupal\node\Entity\Node;
use Drupal\wmcontent\Service\Snapshot\SnapshotBuilderBase;

/**
 * Snapshots the title of the child nodes in the kernel tests.
 *
 * @SnapshotBuilder(
 *     entity_type = "node",
 *     bundle = "child_bundle",
 * )
 */
class ChildSnapshotBuilder extends SnapshotBuilderBase
{
    public const VERSION = '2026/12/21 12:00';

    public function normalize(EntityInterface $block): array
    {
        return [
            'type' => $block->bundle(),
            'title' => (string) $block->label(),
        ];
    }

    public function denormalize(array $data, string $sourceLangcode, string $targetLangcode): EntityInterface
    {
        return Node::create([
            'type' => $data['type'],
            'title' => $data['title'],
            'langcode' => $targetLangcode,
            'wmcontent_parent' => $data['wmcontent_parent'][0]['value'],
            'wmcontent_parent_type' => $data['wmcontent_parent_type'][0]['value'],
            'wmcontent_container' => $data['wmcontent_container'][0]['value'],
        ]);
    }
}
