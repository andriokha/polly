<?php

declare(strict_types=1);

namespace Drupal\polly\Hook;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Responds to hook_help().
 */
class Help implements ContainerInjectionInterface {

  use AutowireTrait;
  use StringTranslationTrait;

  /**
   * Creates the object.
   *
   * @param \Drupal\Core\StringTranslation\TranslationInterface $string_translation
   *   The string translation service.
   */
  public function __construct(
    TranslationInterface $string_translation,
  ) {
    $this->setStringTranslation($string_translation);
  }

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match): string|array|null {
    switch ($route_name) {
      case 'polly.settings.lexicons':
        $context = [
          ':order_link' => 'https://docs.aws.amazon.com/polly/latest/dg/lexicons-applying.html',
          ':link' => 'https://docs.aws.amazon.com/polly/latest/dg/managing-lexicons.html',
        ];
        $message = '<p>' . $this->t("Lexicons let you alter the pronunciation of words or symbols in specific languages. If you have uploaded any lexicons, you can enable or disable them by dragging them into the appropriate section. Enabled lexicons will be applied in order (<a href=\":order_link\">more details<span class='visually-hidden'> about ordering lexicons</span></a>). For further information see <a href=\":link\">the Polly documentation</a>.", $context) . '</p>';
        $message .= '<p>' . $this->t("If you don't see a new lexicon in the list, or if you still see an old deleted lexicon, press the <i>Refresh lexicons</i> button to get the latest data.") . '</p>';
        return $message;
    }
    return NULL;
  }

}
