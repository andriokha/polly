<?php

namespace Drupal\polly;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Site\Settings;

/**
 * Converts entities to HTML.
 *
 * @todo Add an event for modifying the build array.
 * @todo Move debug bit out to separate module, and make it work for all
 *   sources.
 * @todo There's not much to it, but this isn't really tied to Polly and could
 *   live in an external module.
 */
class EntityRenderer {

  /**
   * Creates the renderer.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   The renderer.
   */
  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly RendererInterface $renderer,
  ) {}

  /**
   * Renders the entity
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity to render.
   * @param string $view_mode
   *   The view mode that should be used to render the entity.
   * @param string $langcode
   *   (optional) For which language the entity should be rendered, defaults to
   *   the current content language.
   *
   * @return string
   *   The rendered output.
   */
  public function render(EntityInterface $entity, string $view_mode, ?string $langcode = NULL): string {
    $builder = $this->entityTypeManager->getViewBuilder($entity->getEntityTypeId());
    $build = $builder->view($entity, $view_mode, $langcode);
    $out = (string) $this->renderer->renderInIsolation($build);
    return $this->processHtml($out);
  }

  /**
   * Processes the HTML before returning it.
   *
   * It currently just has a horrendously primitive method for truncating text
   * before sending to help reduce bills while developing.
   *
   * @param string $html
   *   The text to process.
   *
   * @return string
   *   The processed HTML.
   */
  public function processHtml(string $html): string {
    $to_keep = Settings::get('polly_debug_trim');
    if (!$to_keep) {
      return $html;
    }
    // Remove HTML comments.
    $html = preg_replace('/<!--(.|\s)*?-->/', '', $html);
    assert($html !== NULL);

    $cut_size = mb_strlen($html) - $to_keep;
    if ($cut_size > 0) {
      $html = Html::normalize(mb_substr($html, 0, $to_keep));
      $html .= "\n\nDebug mode: the remaining $cut_size characters have been removed.";
    }

    return $html;
  }

}
