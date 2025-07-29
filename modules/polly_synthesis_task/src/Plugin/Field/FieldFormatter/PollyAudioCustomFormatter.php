<?php

declare(strict_types=1);

namespace Drupal\polly_synthesis_task\Plugin\Field\FieldFormatter;

use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface;

/**
 * Provides a Polly media custom formatter.
 *
 * It provides an unstyled customizable formatter.
 */
#[FieldFormatter(
  id: self::PLUGIN_ID,
  label: new TranslatableMarkup('Custom audio player (Polly)'),
  field_types: [
    'entity_reference',
  ],
  weight: 20,
)]
class PollyAudioCustomFormatter extends PollyAudioFormatterBase {

  /**
   * The plugin ID.
   *
   * @var string
   */
  public const PLUGIN_ID = 'polly_synthesis_task_audio_custom';

  /**
   * {@inheritdoc}
   */
  protected function viewCompleted(SynthesisTaskInterface $task): array {
    return [
      '#type' => 'component',
      '#component' => 'polly_synthesis_task:audio-custom',
      '#props' => [
        'url' => $task->getOutputUri(),
        'type' => $task->getOutputMimeType(),
      ],
    ];
  }

}
