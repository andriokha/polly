<?php

declare(strict_types=1);

namespace Drupal\polly_synthesis_task\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\link\LinkItemInterface;
use Drupal\polly\SynthesisTask\TaskStatus;

/**
 * Provides the Synthesis Task entity.
 *
 * @ContentEntityType(
 *   id = "polly_synthesis_task",
 *   label = @Translation("Speech Synthesis Task"),
 *   label_collection = @Translation("Speech Synthesis Tasks"),
 *   label_singular = @Translation("speech synthesis task"),
 *   label_plural = @Translation("speech synthesis tasks"),
 *   label_count = @PluralTranslation(
 *     singular = "@count speech synthesis task",
 *     plural = "@count speech synthesis tasks",
 *   ),
 *   base_table = "polly_synthesis_task",
 *   handlers = {
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\DefaultHtmlRouteProvider",
 *     },
 *     "form" = {
 *       "default" = "Drupal\Core\Entity\ContentEntityForm",
 *       "delete" = "Drupal\Core\Entity\ContentEntityDeleteForm",
 *     },
 *     "storage" = "Drupal\polly_synthesis_task\Entity\Handler\SynthesisTaskStorage",
 *     "storage_schema" = "Drupal\polly_synthesis_task\Entity\Handler\SynthesisTaskStorageSchema",
 *     "list_builder" = "Drupal\Core\Entity\EntityListBuilder",
 *     "views_data" = "Drupal\views\EntityViewsData",
 *   },
 *   admin_permission = "administer polly_synthesis_task entities",
 *   entity_keys = {
 *     "id" = "drupal_id",
 *     "label" = "title",
 *     "uuid" = "uuid",
 *   },
 *   links = {
 *     "delete-form" = "/admin/content/speech-synthesis/{polly_synthesis_task}/delete",
 *   }
 * )
 *
 * @todo Expand fields to store all relevant data and retire the payload field.
 * @todo Add validation on the payload field.
 * @todo Add field for storing some/all of the source text.
 */
class SynthesisTask extends ContentEntityBase implements SynthesisTaskInterface {

  use EntityChangedTrait;

  /**
   * Maps Drupal fields to payload fields.
   *
   * @var array<string, string>
   */
  protected const FIELD_MAP = [
    'output_uri' => 'OutputUri',
    'status' => 'TaskStatus',
    'task_id' => 'TaskId',
    'output_format' => 'OutputFormat',
  ];

  /**
   * {@inheritdoc}
   */
  public function label(): string|TranslatableMarkup|null {
    return $this->id(); // @phpstan-ignore return.type
  }

  /**
   * Creates a new synthesis task from a task payload and array of hashes.
   *
   * @param array $payload
   *   The synthesis task payload from the API.
   * @param array{content: string, request: string} $hashes
   *   An associate array of hashes keyed by:
   *   - content: The hash of the text and text type;
   *   - request: The hash of all the details of the request.
   */
  public static function createFromPayload(array $payload, array $hashes): static {
    if (empty($hashes['content']) || empty($hashes['request'])) {
      throw new \InvalidArgumentException("Can't create polly_synthesis_task entity without content and request hashes.");
    }

    $missing = array_diff(static::FIELD_MAP, array_keys($payload));
    if ($missing) {
      $missing_string = implode(', ', $missing);
      throw new \InvalidArgumentException("Can't create polly_synthesis_task entity without the following fields: $missing_string.");
    }

    $values = array_map(fn (string $key): string => $payload[$key], static::FIELD_MAP) + [
      'payload' => json_encode($payload),
      'content_hash' => $hashes['content'],
      'request_hash' => $hashes['request'],
    ];

    return static::create($values);
  }

  public function getTaskId(): string {
    return $this->get('task_id')->value; // @phpstan-ignore return.type
  }

  public function getStatus(): TaskStatus {
    return TaskStatus::from($this->get('status')->value); // @phpstan-ignore argument.type
  }

  public function setStatus(TaskStatus $status): void {
    $this->set('status', $status->value);
  }

  public function getOutputUri(): string {
    return $this->get('output_uri')->uri; // @phpstan-ignore property.notFound
  }

  public function getOutputFormat(): string {
    return $this->get('output_format')->value; // @phpstan-ignore return.type
  }

  public function getOutputMimeType(): string {
    return match($this->getOutputFormat()) {
      'mp3' => 'audio/mpeg',
      'ogg_vorbis' => 'audio/ogg',
      'pcm' => 'audio/pcm',
      'json' => 'application/json',
    };
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type) {
    /** @var array<string, \Drupal\Core\Field\BaseFieldDefinition> $fields */
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields[$entity_type->getKey('id')]->setLabel(t("Local ID"));

    $fields['task_id'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Remote ID'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 100);

    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t("Task Status"))
      ->setRequired(TRUE)
      ->getFieldStorageDefinition()
      ->setSetting('allowed_values_function', [static::class, 'getTaskStatusOptions']);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t("Created"))
      ->setDescription(t("The time that the entity was created."));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t("Changed"))
      ->setDescription(t("The time that the entity was last edited."));

    // @todo Move all payload data to field API?
    $fields['payload'] = BaseFieldDefinition::create('string')
      ->setLabel(t("Task Payload"))
      ->setDescription(t("The API payload."))
      ->setSetting('max_length', 7 * 1024);

    $fields['output_uri'] = BaseFieldDefinition::create('link')
      ->setLabel(t('Output URI'))
      ->setRequired(TRUE)
      ->setTranslatable(FALSE)
      ->setSettings([
        'link_type' => LinkItemInterface::LINK_EXTERNAL,
        'title' => DRUPAL_DISABLED,
      ]);

    $fields['output_format'] = BaseFieldDefinition::create('string')
      ->setLabel(t("Output Format"))
      ->setRequired(TRUE)
      ->setSetting('max_length', 20);

    $fields['request_hash'] = BaseFieldDefinition::create('string')
      ->setLabel(t("Request Hash"))
      ->setRequired(TRUE)
      ->setDescription(t("A hash of the request options."))
      ->setSetting('max_length', 64)
      ->setSetting('is_ascii', TRUE);

    $fields['content_hash'] = BaseFieldDefinition::create('string')
      ->setLabel(t("Content Hash"))
      ->setRequired(TRUE)
      ->setDescription(t("A hash of the text and format."))
      ->setSetting('max_length', 64)
      ->setSetting('is_ascii', TRUE);

    return $fields;
  }

  /**
   * Implements callback_allowed_values_function().
   *
   * @return array<string, string|\Stringable>
   *
   * @see options_allowed_values()
   */
  public static function getTaskStatusOptions(FieldStorageDefinitionInterface $definition, ?FieldableEntityInterface $entity = NULL, bool &$cacheable = NULL): array {
    return [
      TaskStatus::Scheduled->value => t("Scheduled"),
      TaskStatus::InProgress->value => t("In progress"),
      TaskStatus::Completed->value => t("Completed"),
      TaskStatus::Failed->value => t("Failed"),
    ];
  }

}
