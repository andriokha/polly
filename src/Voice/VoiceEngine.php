<?php

declare(strict_types=1);

namespace Drupal\polly\Voice;

use Drupal\polly\Utility\EnumValuesTrait;

enum VoiceEngine: string {

  use EnumValuesTrait;

  case Standard = 'standard';

  case Neural = 'neural';

  case Generative = 'generative';

  case LongForm = 'long-form';

  /**
   * Returns a translated options array ordered by cost ascending.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   An associative array of voice engine labels keyed by ID.
   */
  public static function options(): array {
    $options = ['context' => 'Amazon Polly voice engine'];
    return [
      VoiceEngine::Standard->value => t("Standard", [], $options),
      VoiceEngine::Neural->value => t("Neural", [], $options),
      VoiceEngine::Generative->value => t("Generative", [], $options),
      VoiceEngine::LongForm->value => t("Long-form", [], $options),
    ];
  }

}
