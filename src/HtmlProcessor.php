<?php

declare(strict_types=1);

namespace Drupal\polly;

use Drupal\Component\Utility\Html;

/**
 * Processes HTML into text for synthesis.
 */
class HtmlProcessor {

  /**
   * Convert HTML to text for synthesis.
   *
   * It's currently very primitive. (For better results we can already use
   * SSML.)
   *
   * @param string $html
   *   The HTML.
   *
   * @return string
   *   The text.
   */
  public function htmlToText(string $html): string {
    $html = str_replace('><', '> <', $html);
    $html = Html::decodeEntities($html);
    return strip_tags($html);
  }

}
