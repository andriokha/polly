<?php

namespace Drupal\polly_media\Plugin\Field;

use Drupal\Core\TypedData\ComputedItemListTrait;
use Drupal\Core\Field\FieldItemList;
use Drupal\media\MediaInterface;
use Drupal\polly_media\Plugin\media\Source\SynthesisTask;

/**
 * Computes a link field from a synthesis task's output URI.
 *
 * @extends \Drupal\Core\Field\FieldItemList<\Drupal\link\Plugin\Field\FieldType\LinkItem>
 */
class ComputedOutputUri extends FieldItemList {

  use ComputedItemListTrait;

  /**
   * Compute the link field.
   */
  protected function computeValue(): void {
    $media = $this->getEntity();
    assert($media instanceof MediaInterface);
    $source = $media->getSource();
    assert($source instanceof SynthesisTask);
    $task = $source->getTask($media);
    if (!$task) {
      return;
    }
    $this->list[0] = $this->createItem(0, $task->getOutputUri());
  }

}
