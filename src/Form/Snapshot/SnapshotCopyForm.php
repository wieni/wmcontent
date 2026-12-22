<?php

namespace Drupal\wmcontent\Form\Snapshot;

use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\RedirectCommand;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\Element\EntityAutocomplete;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\TypedData\TranslatableInterface;
use Drupal\Core\Url;
use Drupal\wmcontent\WmContentContainerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Copy the content blocks of another page or translation onto this host.
 */
class SnapshotCopyForm extends SnapshotFormBase
{
    protected const DETAILS_WRAPPER = 'wmcontent-snapshot-copy-details';
    protected const PREVIEW_WRAPPER = 'wmcontent-snapshot-copy-preview';

    /**
     * The translation whose content blocks are previewed, set by ::buildDetails.
     *
     * @var \Drupal\Core\Entity\EntityInterface|null
     */
    protected $previewSource;

    /** @var \Drupal\wmcontent\Service\Snapshot\SnapshotService */
    protected $snapshotService;
    /** @var \Drupal\wmcontent\Service\Snapshot\HostSnapshotService */
    protected $hostSnapshotService;
    /** @var \Drupal\wmcontent\WmContentManagerInterface */
    protected $contentManager;
    /** @var \Drupal\Core\Entity\EntityTypeManagerInterface */
    protected $entityTypeManager;
    /** @var \Drupal\Core\Entity\EntityTypeBundleInfoInterface */
    protected $bundleInfo;
    /** @var \Drupal\Core\Language\LanguageManagerInterface */
    protected $languageManager;

    public static function create(ContainerInterface $container)
    {
        /** @var static $form */
        $form = parent::create($container);
        $form->snapshotService = $container->get('wmcontent.snapshot');
        $form->hostSnapshotService = $container->get('wmcontent.snapshot.host');
        $form->contentManager = $container->get('wmcontent.manager');
        $form->entityTypeManager = $container->get('entity_type.manager');
        $form->bundleInfo = $container->get('entity_type.bundle.info');
        $form->languageManager = $container->get('language_manager');

        return $form;
    }

    public function getFormId()
    {
        return 'wmcontent_snapshot_copy';
    }

    public function buildForm(
        array $form,
        FormStateInterface $form_state,
        ?WmContentContainerInterface $contentContainer = null,
        ?EntityInterface $host = null
    ) {
        if (!$host || !$contentContainer) {
            return $form;
        }
        $this->container = $contentContainer;
        $this->host = $host;

        $form = parent::buildForm($form, $form_state);
        $input = $form_state->getUserInput();

        $form['source_page'] = [
            '#type' => 'entity_autocomplete',
            '#title' => $this->t('Page'),
            '#description' => $this->t('This page by default. Type to search for another page.'),
            '#target_type' => $host->getEntityTypeId(),
            '#selection_settings' => [
                'target_bundles' => array_keys($this->getHostBundles()),
            ],
            '#validate_reference' => false,
            '#maxlength' => 1024,
            '#default_value' => $host,
            '#ajax' => [
                'callback' => '::updateDetails',
                'wrapper' => self::DETAILS_WRAPPER,
                'event' => 'autocompleteclose change',
            ],
            '#limit_validation_errors' => [],
            '#weight' => -10,
        ];

        $form['details'] = [
            '#type' => 'container',
            '#attributes' => ['id' => self::DETAILS_WRAPPER],
            '#weight' => -5,
        ] + $this->buildDetails($form_state, $input);

        // As in the restore form: the buttons, then the content blocks.
        // Not an 'actions' element: the dialog would move the button into its
        // button pane, away from the cancel link, unlike the other forms.
        $form['actions'] = [
            '#weight' => 5,
            'submit' => $this->createSubmitButton('Copy content blocks'),
            'cancel' => [
                '#type' => 'link',
                '#title' => $this->t('Cancel'),
                '#url' => $this->getOverviewUrl(),
            ],
        ];

        $form['preview'] = [
            '#type' => 'container',
            '#attributes' => ['id' => self::PREVIEW_WRAPPER],
            '#weight' => 10,
        ] + ($this->previewSource ? $this->buildPreview($this->previewSource) : []);

        return $form;
    }

    public function updateDetails(array $form, FormStateInterface $form_state): AjaxResponse
    {
        $response = new AjaxResponse();
        $response->addCommand(new ReplaceCommand('#' . self::DETAILS_WRAPPER, $form['details']));
        $response->addCommand(new ReplaceCommand('#' . self::PREVIEW_WRAPPER, $form['preview']));

        return $response;
    }

    public function validateForm(array &$form, FormStateInterface $form_state)
    {
        $input = $form_state->getUserInput();
        $source = $this->getSourceHost($input);
        if (!$source) {
            $form_state->setErrorByName('source_page', $this->t('Choose a page from the list.'));
            return $form;
        }

        $languages = $this->getSourceLanguages($source);
        $langcode = (string) ($input['source_langcode'] ?? '');
        if (!isset($languages[$langcode])) {
            $form_state->setErrorByName('source_langcode', $this->t('Choose a language that has content blocks.'));
            return $form;
        }

        $translation = $this->getTranslation($source, $langcode);
        $skipped = $this->hostSnapshotService->getBlocksWithoutBuilder($translation, $this->container);
        if (count($skipped) === $languages[$langcode]) {
            $form_state->setErrorByName('source_langcode', $this->t('None of these content blocks can be copied.'));
        }

        return $form;
    }

    public function submitForm(array &$form, FormStateInterface $form_state)
    {
        $input = $form_state->getUserInput();
        $source = $this->getTranslation(
            $this->getSourceHost($input),
            (string) $input['source_langcode']
        );
        $languageName = $source->language()->getName();

        /** @var \Drupal\user\UserInterface $user */
        $user = $this->entityTypeManager->getStorage('user')->load($this->currentUser()->id());

        $snapshot = $this->hostSnapshotService->createSnapshotFromHost(
            $source,
            $this->container,
            $user,
            (string) $this->t('Copied from @language: @page', [
                '@language' => $languageName,
                '@page' => (string) $source->label(),
            ])
        );
        $snapshot->setHost($this->host);
        $snapshot->setContainer($this->container);
        $snapshot->save();

        $results = $this->hostSnapshotService->restore(
            $snapshot,
            $this->container,
            $this->host,
            !empty($input['keep_blocks']),
            '',
            $this->currentUser()
        );

        $this->messenger()->addStatus($this->formatPlural(
            count($results),
            'Copied 1 content block from %page (@language).',
            'Copied @count content blocks from %page (@language).',
            ['%page' => (string) $source->label(), '@language' => $languageName]
        ));

        $skipped = $this->hostSnapshotService->getBlocksWithoutBuilder($source, $this->container);
        if ($skipped) {
            $this->messenger()->addWarning($this->t('Not copied, because this type of content block cannot be copied: @blocks.', [
                '@blocks' => implode(', ', array_map(
                    fn (EntityInterface $block) => $this->getBlockDescription($block),
                    $skipped
                )),
            ]));
        }

        foreach ($results as $result) {
            foreach ($result->getViolations() as $violation) {
                $this->messenger()->addWarning($this->t('@block: @message', [
                    '@block' => $this->getBlockDescription($result->getEntity()),
                    '@message' => $violation->getMessage(),
                ]));
            }
        }

        $form_state->setRedirectUrl($this->getOverviewUrl());

        return $form;
    }

    public function onAjax(array $form, FormStateInterface $formState)
    {
        // Reload the content blocks overview: it shows the copied blocks and
        // the messages set in ::submitForm.
        $response = new AjaxResponse();
        $response->addCommand(new RedirectCommand($formState->getRedirect()->toString()));

        return $response;
    }

    protected function buildDetails(FormStateInterface $formState, array $input): array
    {
        $details = [];
        $this->previewSource = null;
        $source = $this->getSourceHost($input);

        if (!$source) {
            $details['empty'] = [
                '#markup' => '<p>' . $this->t('Choose a page from the list.') . '</p>',
            ];
            return $details;
        }

        $languages = $this->getSourceLanguages($source);
        if (!$languages) {
            $details['empty'] = [
                '#markup' => '<p>' . ($this->isCurrentHost($source)
                    ? $this->t('No other translation of this page has content blocks.')
                    : $this->t('This page has no content blocks.')) . '</p>',
            ];
            return $details;
        }

        $langcode = (string) ($input['source_langcode'] ?? '');
        if (!isset($languages[$langcode])) {
            $langcode = $this->getDefaultLangcode($source, $languages);
            $input['source_langcode'] = $langcode;
            $formState->setUserInput($input);
        }

        $options = [];
        foreach ($languages as $code => $count) {
            $options[$code] = $this->formatPlural($count, '@language · 1 block', '@language · @count blocks', [
                '@language' => $this->languageManager->getLanguage($code)?->getName() ?? $code,
            ]);
        }

        $details['source_langcode'] = [
            '#type' => 'select',
            '#title' => $this->t('Language'),
            '#description' => $this->t('Only translations with content blocks are listed.'),
            '#options' => $options,
            '#default_value' => $langcode,
            '#ajax' => [
                'callback' => '::updateDetails',
                'wrapper' => self::DETAILS_WRAPPER,
            ],
            '#limit_validation_errors' => [],
        ];

        $this->previewSource = $this->getTranslation($source, $langcode);

        $existing = count($this->contentManager->getContent($this->host, $this->container->id()));
        $details['keep_blocks'] = [
            '#type' => 'checkbox',
            '#title' => $this->t('Keep existing content blocks'),
            '#default_value' => $this->container->getSnapshotRestoreKeepBlocks(),
        ];

        if ($existing === 0) {
            $details['keep_blocks']['#description'] = $this->t('This translation has no content blocks yet.');
            return $details;
        }

        $details['keep_blocks_warning'] = [
            '#type' => 'container',
            '#attributes' => ['class' => ['messages', 'messages--warning']],
            '#states' => [
                'visible' => [':input[name="keep_blocks"]' => ['checked' => false]],
            ],
            'text' => [
                '#markup' => $this->formatPlural(
                    $existing,
                    'The content block on this translation will be deleted and replaced by the copied blocks.',
                    'The @count content blocks on this translation will be deleted and replaced by the copied blocks.'
                ),
            ],
        ];
        $details['keep_blocks_info'] = [
            '#type' => 'container',
            '#states' => [
                'visible' => [':input[name="keep_blocks"]' => ['checked' => true]],
            ],
            'text' => [
                '#markup' => $this->formatPlural(
                    $existing,
                    'The copied blocks are added after the content block this translation already has.',
                    'The copied blocks are added after the @count content blocks this translation already has.'
                ),
            ],
        ];

        return $details;
    }

    protected function buildPreview(EntityInterface $source): array
    {
        /** @var \Drupal\user\UserInterface $user */
        $user = $this->entityTypeManager->getStorage('user')->load($this->currentUser()->id());
        $snapshot = $this->hostSnapshotService->createSnapshotFromHost($source, $this->container, $user, 'preview');

        $preview = [];
        try {
            $results = $this->snapshotService->denormalize($snapshot, $this->container, $this->host);
        } catch (\Exception $e) {
            $preview['error'] = [
                '#markup' => '<p>' . $this->t('These content blocks cannot be copied: @error', ['@error' => $e->getMessage()]) . '</p>',
            ];
            return $preview;
        }

        $rows = [];
        foreach ($this->contentManager->getContent($source, $this->container->id()) as $block) {
            $row = [
                'type' => $this->getBundleLabel($block),
                'label' => (string) $block->label(),
                'message' => '',
            ];

            if (!$this->snapshotService->isSnapshotable($block)) {
                $row['message'] = $this->t('Cannot be copied');
                $rows[] = ['data' => $row, 'class' => ['error']];
                continue;
            }

            $result = array_shift($results);
            $messages = [];
            foreach ($result ? $result->getViolations() : [] as $violation) {
                $messages[] = $violation->getMessage();
            }
            $row['message'] = ['data' => ['#markup' => implode('<br>', $messages)]];
            $rows[] = $messages ? ['data' => $row, 'class' => ['warning']] : $row;
        }

        // The same heading and table as the preview of the restore form.
        $preview['title'] = [
            '#markup' => '<h2>Content of snapshot:</h2>',
        ];
        $preview['table'] = [
            '#type' => 'table',
            '#header' => ['Type', 'Label', 'Message'],
            '#rows' => $rows,
        ];

        return $preview;
    }

    protected function getSourceHost(array $input): ?ContentEntityInterface
    {
        if (!array_key_exists('source_page', $input)) {
            return $this->host instanceof ContentEntityInterface ? $this->host : null;
        }

        $id = EntityAutocomplete::extractEntityIdFromAutocompleteInput((string) $input['source_page']);
        if ($id === null) {
            return null;
        }

        $source = $this->entityTypeManager->getStorage($this->host->getEntityTypeId())->load($id);
        if (
            !$source instanceof ContentEntityInterface
            || !array_key_exists($source->bundle(), $this->getHostBundles())
            || !$source->access('view')
        ) {
            return null;
        }

        return $source;
    }

    /** @return int[] */
    protected function getSourceLanguages(EntityInterface $source): array
    {
        $languages = $this->hostSnapshotService->getTranslationsWithContent($source, $this->container);

        // Copying a translation onto itself makes no sense.
        if ($this->isCurrentHost($source)) {
            unset($languages[$this->host->language()->getId()]);
        }

        return $languages;
    }

    protected function getDefaultLangcode(EntityInterface $source, array $languages): string
    {
        $original = $source instanceof TranslatableInterface
            ? $source->getUntranslated()->language()->getId()
            : $source->language()->getId();

        // From this page: its original language. From another page: the
        // language of this translation, as the pages are likely alike.
        $preferred = $this->isCurrentHost($source)
            ? [$original]
            : [$this->host->language()->getId(), $original];

        foreach ($preferred as $langcode) {
            if (isset($languages[$langcode])) {
                return $langcode;
            }
        }

        return (string) array_key_first($languages);
    }

    protected function getTranslation(EntityInterface $source, string $langcode): EntityInterface
    {
        if ($source instanceof TranslatableInterface && $source->hasTranslation($langcode)) {
            return $source->getTranslation($langcode);
        }

        return $source;
    }

    protected function isCurrentHost(EntityInterface $source): bool
    {
        return $source->getEntityTypeId() === $this->host->getEntityTypeId()
            && (string) $source->id() === (string) $this->host->id();
    }

    protected function getHostBundles(): array
    {
        return $this->container->getHostBundles() ?: $this->container->getHostBundlesAll();
    }

    protected function getBundleLabel(EntityInterface $block): string
    {
        $bundles = $this->bundleInfo->getBundleInfo($block->getEntityTypeId());

        return (string) ($bundles[$block->bundle()]['label'] ?? $block->bundle());
    }

    protected function getBlockDescription(EntityInterface $block): string
    {
        $label = trim((string) $block->label());

        return $label === ''
            ? $this->getBundleLabel($block)
            : sprintf('%s “%s”', $this->getBundleLabel($block), mb_strimwidth($label, 0, 40, '…'));
    }

    protected function getOverviewUrl(): Url
    {
        return Url::fromRoute(
            "entity.{$this->host->getEntityTypeId()}.wmcontent_overview",
            [
                $this->host->getEntityTypeId() => $this->host->id(),
                'container' => $this->container->id(),
            ]
        );
    }
}
