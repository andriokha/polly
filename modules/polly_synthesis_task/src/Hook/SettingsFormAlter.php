<?php

declare(strict_types=1);

namespace Drupal\polly_synthesis_task\Hook;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Alters in settings on the Polly configuration form.
 */
class SettingsFormAlter {

  use StringTranslationTrait;

  /**
   * Adds entity settings to the Polly settings form.
   *
   * @param array $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function pollySettingsAlter(array &$form, FormStateInterface $form_state): void {
    $form['synthesis_task'] = [
      '#type' => 'fieldset',
      '#title' => $this->t("Synthesis task entities"),
      //      '#description' => $this->t("These settings ."),
    ];

    $form['synthesis_task']['auto_delete_s3_object'] = [
      '#type' => 'checkbox',
      '#title' => $this->t("Delete S3 object with entity"),
      '#description' => $this->t("Check this to ensure the S3 audio file is deleted when a synthesis task is deleted."),
      '#config_target' => 'polly_synthesis_task.settings:auto_delete_s3_object',
    ];
  }

}
