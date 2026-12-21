<?php

namespace Drupal\wmcontent\Form;

use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\wmcontent\WmContentContainerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * @property WmContentContainerInterface $entity
 */
class WmContentContainerForm extends EntityForm
{
    /** @var MessengerInterface */
    protected $messenger;

    public static function create(ContainerInterface $container)
    {
        $instance = parent::create($container);
        $instance->messenger = $container->get('messenger');

        return $instance;
    }

    public function form(array $form, FormStateInterface $form_state)
    {
        if ($this->operation === 'edit') {
            $form['#title'] = $this->t('Edit container: @name', ['@name' => $this->entity->getLabel()]);
        }

        $entityTypeOptions = $this->getEntityTypeOptions();

        $form['wrapper'] = [
            '#prefix' => '<div id="wholewrapper">',
            '#suffix' => '</div>',
        ];

        $form['wrapper']['label'] = [
            '#type' => 'textfield',
            '#title' => $this->t('Container name'),
            '#default_value' => (string) $this->entity->label(),
            '#size' => 30,
            '#required' => true,
            '#maxlength' => 64,
            '#description' => $this->t('The name for this container.'),
        ];

        $form['wrapper']['id'] = [
            '#type' => 'machine_name',
            '#default_value' => $this->entity->id(),
            '#required' => true,
            '#disabled' => !$this->entity->isNew(),
            '#size' => 30,
            '#maxlength' => 64,
            '#machine_name' => [
                'exists' => '\Drupal\wmcontent\Entity\WmContentContainer::load',
            ],
        ];

        $form['wrapper']['host_entity_type'] = [
            '#type' => 'select',
            '#title' => $this->t('Host entity type'),
            '#default_value' => $this->entity->getHostEntityType(),
            '#empty_option' => $this->t('Choose an entity type'),
            '#options' => $entityTypeOptions,
            '#validated' => true,
            '#required' => true,
            '#description' => $this->t('The host entity type to which attach content to.'),
            '#ajax' => [
                'callback' => '::updateForm',
                'wrapper' => 'wholewrapper',
                'progress' => [
                    'type' => 'throbber',
                    'message' => $this->t('Updating bundles...'),
                ],
            ],
        ];

        if ($hostBundles = $this->entity->getHostBundlesAll()) {
            $form['wrapper']['host_bundles_fieldset'] = [
                '#title' => t('Host bundles'),
                '#prefix' => '<div id="host-checkboxes-div">',
                '#suffix' => '</div>',
                '#type' => 'fieldset',
                '#description' => t('Allowed bundles in this type.'),
            ];

            $form['wrapper']['host_bundles_fieldset']['host_bundles'] = [
                '#type' => 'checkboxes',
                '#options' => $hostBundles,
                '#default_value' => array_keys($this->entity->getHostBundles()),
            ];
        }

        $form['wrapper']['child_entity_type'] = [
            '#type' => 'select',
            '#title' => $this->t('Child entity type'),
            '#default_value' => $this->entity->getChildEntityType(),
            '#empty_option' => $this->t('Choose an entity type'),
            '#options' => $entityTypeOptions,
            '#validated' => true,
            '#required' => true,
            '#description' => $this->t('The child entity type to which attach content to.'),
            '#ajax' => [
                'callback' => '::updateForm',
                'wrapper' => 'wholewrapper',
                'progress' => [
                    'type' => 'throbber',
                    'message' => $this->t('Updating bundles...'),
                ],
            ],
        ];

        if ($childBundles = $this->entity->getChildBundlesAll()) {
            $form['wrapper']['child_bundles_fieldset'] = [
                '#title' => t('Child Bundles'),
                '#prefix' => '<div id="child-checkboxes-div">',
                '#suffix' => '</div>',
                '#type' => 'fieldset',
                '#description' => t('Allowed bundles in this type.'),
            ];

            $form['wrapper']['child_bundles_fieldset']['child_bundles'] = [
                '#type' => 'checkboxes',
                '#options' => $childBundles,
                '#default_value' => array_keys($this->entity->getChildBundles()),
            ];

            $form['wrapper']['child_bundles_default'] = [
                '#title' => t('Default'),
                '#type' => 'select',
                '#options' => $childBundles,
                '#default_value' => $this->entity->getChildBundlesDefault(),
                '#empty_value' => '',
            ];
        }

        $form['hide_single_option_sizes'] = [
            '#type' => 'checkbox',
            '#default_value' => $this->entity->getHideSingleOptionSizes(),
            '#title' => $this->t('Hide single option sizes'),
        ];

        $form['hide_single_option_alignments'] = [
            '#type' => 'checkbox',
            '#default_value' => $this->entity->getHideSingleOptionAlignments(),
            '#title' => $this->t('Hide single option alignments'),
        ];

        $form['show_size_column'] = [
            '#type' => 'checkbox',
            '#default_value' => $this->entity->getShowSizeColumn(),
            '#title' => $this->t('Show the size column'),
        ];

        $form['show_alignment_column'] = [
            '#type' => 'checkbox',
            '#default_value' => $this->entity->getShowAlignmentColumn(),
            '#title' => $this->t('Show the alignment column'),
        ];

        $form['snapshots_enabled'] = [
            '#type' => 'checkbox',
            '#default_value' => $this->entity->hasSnapshotsEnabled(),
            '#title' => $this->t('Enable snapshots'),
        ];

        $form['snapshot_restore_keep_blocks'] = [
            '#type' => 'checkbox',
            '#default_value' => $this->entity->getSnapshotRestoreKeepBlocks(),
            '#title' => $this->t('Keep existing content blocks when restoring snapshots'),
            '#description' => $this->t('When enabled, the "keep existing content blocks" toggle will be checked by default in the snapshot restore form.'),
            '#states' => [
                'visible' => [
                    ':input[name="snapshots_enabled"]' => ['checked' => true],
                ],
            ],
        ];

        $form['snapshot_copy_from_page_enabled'] = [
            '#type' => 'checkbox',
            '#default_value' => (bool) $this->entity->get('snapshot_copy_from_page_enabled'),
            '#title' => $this->t('Allow copying content blocks from another page'),
            '#description' => $this->t('Adds a "Copy from another page" button to the content blocks overview, and the same option to the snapshot import form. Editors pick a page and one of its translations instead of pasting snapshot code.'),
            '#states' => [
                'visible' => [
                    ':input[name="snapshots_enabled"]' => ['checked' => true],
                ],
            ],
        ];

        $form['inline_render_enabled'] = [
            '#type' => 'checkbox',
            '#default_value' => $this->entity->hasInlineRenderEnabled(),
            '#title' => $this->t('Enable inline render of page'),
        ];

        return parent::form($form, $form_state);
    }

    public function save(array $form, FormStateInterface $form_state)
    {
        // Prevent leading and trailing spaces.
        $this->entity->set('label', trim((string) $this->entity->label()));

        $host_bundles = $this->entity->get('host_bundles');
        $host_bundles = array_filter($host_bundles);
        uasort($host_bundles, static function ($a, $b) {
            return $a <=> $b;
        });
        $this->entity->set('host_bundles', $host_bundles);

        $child_bundles = $this->entity->get('child_bundles');
        $child_bundles = array_filter($child_bundles);
        uasort($child_bundles, static function ($a, $b) {
            return $a <=> $b;
        });
        $this->entity->set('child_bundles', $child_bundles);

        $status = $this->entity->save();

        $action = $status === SAVED_UPDATED ? 'updated' : 'added';

        $this->messenger->addStatus($this->t(
            'Container %label has been %action.',
            [
                '%label' => (string) $this->entity->label(),
                '%action' => $action,
            ]
        ));
        $this->logger('wmcontent')->notice(
            'Container %label has been %action.',
            [
                '%label' => (string) $this->entity->label(),
                '%action' => $action,
            ]
        );

        $form_state->setRedirect('wmcontent.collection');
    }

    public function updateForm($form, FormStateInterface $form_state)
    {
        $form_state->setRebuild(true);

        return $form['wrapper'];
    }

    protected function actions(array $form, FormStateInterface $form_state)
    {
        $actions = parent::actions($form, $form_state);
        $actions['submit']['#value'] = $this->t('Update container');

        if ($this->entity->isNew()) {
            $actions['submit']['#value'] = $this->t('Add container');
        }

        return $actions;
    }

    protected function getEntityTypeOptions(): array
    {
        $entityTypes = array_filter(
            $this->entityTypeManager->getDefinitions(),
            static function (EntityTypeInterface $entityType) {
                return $entityType instanceof ContentEntityTypeInterface
                    && $entityType->hasLinkTemplate('canonical');
            }
        );

        $options = [];
        foreach ($entityTypes as $id => $entityType) {
            $options[$id] = $entityType->getLabel();
        }

        ksort($options);

        return $options;
    }
}
