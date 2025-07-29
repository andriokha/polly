<?php

declare(strict_types=1);

namespace Drupal\polly_synthesis_task\Plugin\Field\FieldFormatter;

use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface;

/**
 * Provides a basic Polly media formatter.
 *
 * It uses an audio element and lets the browser handle controls.
 *
 * @todo Move to Polly Synthesis Task.
 */
#[FieldFormatter(
  id: self::PLUGIN_ID,
  label: new TranslatableMarkup('Basic audio player (Polly)'),
  field_types: [
    'entity_reference',
  ],
  weight: 20,
)]
class PollyAudioFormatter extends PollyAudioFormatterBase {

  /**
   * The plugin ID.
   *
   * @var string
   */
  public const PLUGIN_ID = 'polly_synthesis_task_audio';

  /**
   * {@inheritdoc}
   */
  public function settingsForm(array $form, FormStateInterface $form_state) {
    $form = parent::settingsForm($form, $form_state);

    $form['controls'] = [
      '#title' => $this->t('Display controls'),
      '#type' => 'checkbox',
      '#default_value' => $this->getSetting('controls'),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function settingsSummary() {
    $summary = parent::settingsSummary();

    if ($this->getSetting('controls')) {
      $summary[] = $this->t('Audio controls displayed.');
    }
    else {
      $summary[] = $this->t('Audio controls not displayed.');
    }

    return $summary;
  }

  /**
   * {@inheritdoc}
   */
  public static function defaultSettings() {
    $settings['controls'] = TRUE;
    return $settings;
  }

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
        'controls' => TRUE,
        'controlsList' => ['nodownload'],
      ],
    ];
  }

}
