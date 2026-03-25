<?php

declare(strict_types=1);

namespace Drupal\polly_media\Hook;

use Drupal\Component\Utility\NestedArray;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Field\EntityReferenceFieldItemListInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Utility\Error;
use Drupal\media\Entity\MediaType;
use Drupal\media\MediaInterface;
use Drupal\polly\Event\GetLanguageEvent;
use Drupal\polly\Voice\Voice;
use Drupal\polly\Voice\VoiceEngine;
use Drupal\polly\Voice\VoiceManagerInterface;
use Drupal\polly_media\Plugin\media\Source\SynthesisTask;
use Drupal\polly_media\TaskMediaFactory;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use function \iter\func\method;

/**
 * Alters widget and entity forms to support populating a media field.
 *
 * This adds the option to media wigets of supporting synthesizing the parent
 * entity and using the resulting media entity. It must be explicitly enabled
 * on the widget. It hasn't been tested with all widgets.
 *
 * @todo Update widget summary.
 */
class MediaWidgetAlter implements ContainerInjectionInterface {

  use AutowireTrait;
  use StringTranslationTrait;

  public function __construct(
    protected readonly AccountInterface $currentAccount,
    protected readonly EntityDisplayRepositoryInterface $entityDisplayRepository,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly TaskMediaFactory $mediaFactory,
    #[Autowire(service: 'logger.channel.polly_media')]
    protected readonly LoggerInterface $logger,
    protected readonly MessengerInterface $messenger,
    TranslationInterface $string_translation,
    protected readonly VoiceManagerInterface $voiceManager,
  ) {
    $this->setStringTranslation($string_translation);
  }

  /**
   * Implements hook_field_widget_third_party_settings_form().
   *
   * Adds the option to synthesize the entity to the media widget settings form.
   */
  #[Hook('field_widget_third_party_settings_form')]
  public function fieldWidgetThirdPartySettingsForm(WidgetInterface $plugin, FieldDefinitionInterface $field_definition, string $form_mode, array $form, FormStateInterface $form_state): array {
    $element = [];
    if ($field_definition->getType() !== 'entity_reference') {
      return $element;
    }
    if ($field_definition->getFieldStorageDefinition()->getSetting('target_type') !== 'media') {
      return $element;
    }
    if (!$this->getMediaBundleOptions()) {
      return $element;
    }

    $element['allow_synthesis'] = [
      '#type' => 'checkbox',
      '#title' => $this->t("Allow speech synthesis"),
      '#default_value' => $plugin->getThirdPartySetting('polly_media', 'allow_synthesis'),
      '#description' => $this->t("If checked, users with the <i>Use Amazon Polly speech synthesis</i> permission will have the choice of using the normal widget or using speech synthesis."),
    ];

    $element['view_mode'] = [
      '#type' => 'select',
      '#title' => $this->t("View mode"),
      '#description' => $this->t("Choose the view mode to render the parent entity in for speech synthesis."),
      '#options' => $this->entityDisplayRepository->getViewModeOptions($field_definition->getTargetEntityTypeId()),
      '#default_value' => $plugin->getThirdPartySetting('polly_media', 'view_mode'),
    ];

    $element['media_bundle'] = [
      '#type' => 'select',
      '#title' => $this->t("Media bundle"),
      '#description' => $this->t("Choose the bundle of the media entity that is created for speech synthesis. It can be different from the bundle created by the widget in normal operation."),
      '#options' => $this->getMediaBundleOptions(),
      '#default_value' => $plugin->getThirdPartySetting('polly_media', 'media_bundle'),
    ];

    $element['select_voice'] = [
      '#type' => 'checkbox',
      '#title' => $this->t("Allow content editors to choose the voice"),
      '#default_value' => $plugin->getThirdPartySetting('polly_media', 'select_voice'),
      '#description' => $this->t("If checked, content editors will have a choice of voices to use when saving content for synthesis."),
    ];

    // @todo Group voices by language.
    // @todo Add select all.
    $wrapper_id = 'select_voice_voices';
    $element['select_voice_engine'] = [
      '#type' => 'radios',
      '#title' => $this->t("Engine"),
      '#options' => VoiceEngine::options(),
      '#required' => TRUE,
      '#default_value' => $plugin->getThirdPartySetting('polly_media', 'select_voice_engine'),
      '#ajax' => [
        'callback' => [static::class, 'selectVoiceEngineAjax'],
        'wrapper' => $wrapper_id,
      ]
    ];

    // Is there a neater way to do this?
    $pieces = ['fields', $field_definition->getName(), 'settings_edit_form', 'third_party_settings', 'polly_media'];
    $get_name = fn (string $field): string => "{$pieces[0]}[" . implode('][', array_slice([...$pieces, $field], 1)) . "]";

    $element_name = $get_name('allow_synthesis');
    $element['view_mode']['#states']['invisible'][":input[name=\"$element_name\"]"]['checked'] = FALSE;
    $element['media_bundle']['#states']['invisible'][":input[name=\"$element_name\"]"]['checked'] = FALSE;
    $element['select_voice']['#states']['invisible'][":input[name=\"$element_name\"]"]['checked'] = FALSE;
    $element['select_voice_engine']['#states']['invisible'][':input[name="' . $get_name('select_voice') . '"]']['checked'] = FALSE;

    $get_value = fn (string $name): mixed =>  $form_state->getValue([...$pieces, $name]);
    $engine = $get_value('select_voice_engine') ?? $plugin->getThirdPartySetting('polly_media', 'select_voice_engine');
    $languages = $this->voiceManager->getAllLanguageNames();
    if ($engine) {
      $voices = $this->voiceManager->getVoices(VoiceEngine::from($engine));
      $countries = $this->voiceManager->getAllCountryNames();
      $parse_language_code = function (string $language_code) use ($languages, $countries): TranslatableMarkup {
        [$language, $country] = explode('-', $language_code);
        return new TranslatableMarkup('@language (@country)', [
          '@language' => $languages[$language],
          '@country' => $countries[$country]
        ]);
      };
      $options = array_map(fn(Voice $voice): TranslatableMarkup => $this->t("@voice - @language - @gender", [
        '@voice' => $voice->getId(),
        '@language' => $parse_language_code($voice->getPrimaryLanguageCode()),
        '@gender' => $voice->getGender()
      ]), $voices);
      $by_language = fn(TranslatableMarkup $a, TranslatableMarkup $b): int
        => $a->getArguments()['@language'] <=> $b->getArguments()['@language'];
      uasort($options, $by_language);

      $element['select_voice_voices'] = [
        '#type' => 'checkboxes',
        '#title' => $this->t("Voices"),
        '#required' => TRUE,
        '#default_value' => $plugin->getThirdPartySetting('polly_media', 'select_voice_voices'),
        '#element_validate' => [[static::class, 'elementValidateFilter']],
        '#options' => $options,
        '#theme_wrappers' => [
          'container' => [
            '#attributes' => ['id' => [$wrapper_id]],
          ],
        ],
      ];
    }
    else {
      $element['select_voice_voices'] = [
        '#type' => 'container',
        '#attributes' => ['id' => $wrapper_id],
      ];
    }

    return $element;
  }

  public static function selectVoiceEngineAjax(array $form, FormStateInterface $form_state): array {
    $parents = array_slice($form_state->getTriggeringElement()['#array_parents'], 0, -2);
    return NestedArray::getValue($form, [...$parents, 'select_voice_voices']);
  }

  /**
   * Form element validation handler; Filters the #value property of an element.
   */
  public static function elementValidateFilter(&$element, FormStateInterface $form_state): void {
    $element['#value'] = array_filter($element['#value']);
    $form_state->setValueForElement($element, $element['#value']);
  }


  /**
   * Implements hook_field_widget_complete_form_alter().
   *
   * Adds the synthesize option to the media widget form.
   */
  #[Hook('field_widget_complete_form_alter')]
  public function fieldWidgetCompleteFormAlter(array &$field_widget_complete_form, FormStateInterface $form_state, array $context): void {
    $widget = $context['widget'];
    assert($widget instanceof WidgetInterface);
    if (!$widget->getThirdPartySetting('polly_media', 'allow_synthesis')) {
      return;
    }

    $form_object = $form_state->getFormObject();
    if (!$form_object instanceof EntityFormInterface) {
      return;
    }

    $entity = $form_object->getEntity();
    if (!$entity instanceof FieldableEntityInterface) {
      return;
    }

    if (!$this->currentAccount->hasPermission('use polly speech synthesis')) {
      return;
    }

    /** @var EntityReferenceFieldItemListInterface<\Drupal\media\MediaInterface> */
    $items = $context['items'];
    $translation_context = ['@type' => $entity->getEntityType()->getSingularLabel()];
    $field_widget_complete_form['polly_media']['#weight'] = 100;
    $field_widget_complete_form['polly_media']['polly_media_entity_to_speech'] = [
      '#type' => 'checkbox',
      '#title' => $this->t("Convert to speech"),
      '#description' => $this->t("Check this to automatically generate an audio file from the updated @type when you save.", $translation_context),
      '#parents' => [...$field_widget_complete_form['widget']['#parents'], 'polly_media_entity_to_speech'],
      '#default_value' => $items->entity?->getSource()->getPluginId() === SynthesisTask::PLUGIN_ID,
      '#field_name' => $items->getName(),
      '#element_validate' => [[static::class, 'entityToSpeechElementValidate']],
      '#view_mode' => $widget->getThirdPartySetting('polly_media', 'view_mode'),
      '#media_bundle' => $widget->getThirdPartySetting('polly_media', 'media_bundle'),
    ];

    $items = $context['items'];
    assert($items instanceof FieldItemListInterface);

    if ($widget->getThirdPartySetting('polly_media', 'select_voice')) {
      $media = $items->entity;
      if ($media) {
        $source = $media->getSource();
        assert($source instanceof SynthesisTask);
        $task = $source->getTask($media);
        if ($task && !$task->get('payload')->isEmpty()) {
          $payload = json_decode($task->get('payload')->value, TRUE);
        }
        $voice_id = $payload['VoiceId'];
      }

      $entity = $items->getEntity();
      $event = new GetLanguageEvent($items->getLangcode(), [
        'field' => $items,
        'entity' => [$entity->getEntityTypeId() => $entity],
      ]);
      $event_dispatcher = \Drupal::service('event_dispatcher');
      assert($event_dispatcher instanceof EventDispatcherInterface);
      $event_dispatcher->dispatch($event);
      $language = $event->langcode;

      $voices = $widget->getThirdPartySetting('polly_media', 'select_voice_voices');
      // Allow the current voice even if it wouldn't normally to make a nicer
      // life for content editors after changing voice settings.
      if (isset($voice_id)) {
        $voices[$voice_id] = $voice_id;
      }
      $voices = array_map(fn (string $voice_id): Voice => $this->voiceManager->getVoice($voice_id), $voices);
      $voices = array_filter($voices, fn (Voice $voice): bool => $voice->supportsLanguage($language));
      $options = array_map(fn (Voice $voice): TranslatableMarkup => $this->t("@name (@gender)", ['@name' => $voice->getId(), '@gender' => $voice->getGender()]), $voices);
      $field_widget_complete_form['polly_media']['polly_media_voice'] = [
        '#type' => 'radios',
        '#title' => $this->t("Voice"),
        '#options' => $options,
        '#default_value' => $voice_id ?? array_key_first($options),
        '#parents' => [...$field_widget_complete_form['widget']['#parents'], 'polly_media_voice'],
        '#states' => [
          'visible' => [
            ":input[name=\"{$items->getName()}[polly_media_entity_to_speech]\"]" => [
              'checked' => TRUE,
            ],
          ],
          'required' => [
            ":input[name=\"{$items->getName()}[polly_media_entity_to_speech]\"]" => [
              'checked' => TRUE,
            ],
          ],
        ],
      ];
    }

    // Hide the widget if the checkbox is checked.
    $field_widget_complete_form['widget']['#states']['invisible'][":input[name=\"{$items->getName()}[polly_media_entity_to_speech]\"]"]['checked'] = TRUE;
  }

  /**
   * Implements hook_form_alter().
   *
   * Adds the synthesize submit handler to entity forms.
   */
  #[Hook('form_alter')]
  public function formAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    $form_object = $form_state->getFormObject();
    if (!$form_object instanceof EntityFormInterface) {
      return;
    }

    $form['actions']['submit']['#submit'][] = [static::class, 'widgetFormSubmitCallback'];
  }

  /**
   * Element validation handler for synthesize checkbox.
   *
   * It doesn't validate, it just sets a flag in the form values for the submit
   * handler.
   *
   * @see ::widgetFormSubmit
   */
  public static function entityToSpeechElementValidate(array &$element, FormStateInterface &$form_state, array &$complete_form): void {
    // If the button was checked,
    $voice_parents = NULL;
    if ($form_state->getValue($element['#parents'])) {
      $voice_parents = [...array_slice($element['#parents'], 0, -1), 'polly_media_voice'];
      $voice_id = $form_state->getValue($voice_parents);
      $value = [
        $element['#field_name'],
        $element['#view_mode'],
        $element['#media_bundle'],
        $voice_id,
      ];
      // We try to require the voice field when it's visible client-side, but we
      // should enforce it server-side.
      if ($voice_id === NULL) {
        $form_state->setErrorByName(implode('][', $voice_parents), t("You must choose a voice"));
      }
      $form_state->set('polly_media_entity_to_speech', $value);
    }
    // Clean up after ourselves: the extra values shouldn't be processed
    // further.
    $values = $form_state->getValues();
    NestedArray::unsetValue($values, $element['#parents']);
    if ($voice_parents) {
      NestedArray::unsetValue($values, $voice_parents);
    }
    $form_state->setValues($values);
  }

  /**
   * Form submit handler for forms with media widgets configured for synthesis.
   */
  protected function widgetFormSubmit(array &$form, FormStateInterface $form_state): void {
    $entity_to_speech = $form_state->get('polly_media_entity_to_speech');
    if (!$entity_to_speech) {
      return;
    }
    /** @var array{string, string, string} $entity_to_speech */
    [$media_field_name, $view_mode, $media_bundle, $voice_id] = $entity_to_speech;

    $form_object = $form_state->getFormObject();
    assert($form_object instanceof EntityFormInterface);
    $entity = $form_object->getEntity();
    assert($entity instanceof FieldableEntityInterface);

    $media_to_task_id = function (?MediaInterface $media): ?string {
      if (!$media) {
        return NULL;
      }
      if ($media->getSource()->getPluginId() !== SynthesisTask::PLUGIN_ID) {
        return NULL;
      }
      // @phpstan-ignore return.type
      return $media->getSource()->getSourceFieldValue($media);
    };

    $media_field = $entity->get($media_field_name);
    // @phpstan-ignore argument.type
    $old_task_id = $media_to_task_id($media_field->entity);
    try {
      $options = ['VoiceId' => $voice_id];
      $new_media = $this->mediaFactory->entityToMedia($entity, $view_mode, $media_bundle, options: $options);
      if ($old_task_id === NULL || $old_task_id !== $media_to_task_id($new_media)) {
        $media_field->set(0, $new_media);
        $entity->save();

        $context = [
          '@entity_type' => $entity->getEntityType()->getSingularLabel(),
          '%label' => $entity->label(),
        ];
        $this->messenger->addStatus($this->t("The @entity_type %label has been queued up for speech synthesis. It should be available shortly.", $context));
      }
    }
    catch (\RuntimeException $exception) {
      Error::logException($this->logger, $exception);
      $context = ['%label' => $entity->label()];
      $this->messenger->addError($this->t("There was a problem converting %label to speech. Please try again later.", $context));
    }
  }

  /**
   * Static form submit handler wrapping ::widgetFormSubmit().
   */
  public static function widgetFormSubmitCallback(array &$form, FormStateInterface $form_state): void {
    $instance = \Drupal::classResolver(static::class);
    assert($instance instanceof static);
    $instance->widgetFormSubmit($form, $form_state);
  }

  /**
   * Gets media bundles using the synthesis task source.
   *
   * @return array<string, string|\Stringable>
   *   An associative array of bundle labels keyed by ID.
   */
  protected function getMediaBundleOptions(): array {
    $media_types = $this->entityTypeManager->getStorage('media_type')
      ->getQuery()
      ->condition('source', SynthesisTask::PLUGIN_ID)
      ->execute();

    // @phpstan-ignore return.type
    return array_map(method('label'), MediaType::loadMultiple($media_types));
  }

}
