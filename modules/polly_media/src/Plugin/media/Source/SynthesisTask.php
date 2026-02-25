<?php

declare(strict_types=1);

namespace Drupal\polly_media\Plugin\media\Source;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\media\Attribute\MediaSource;
use Drupal\media\MediaInterface;
use Drupal\media\MediaSourceBase;
use Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface;

/**
 * Provides a media source from Polly synthesis task entities.
 */
#[MediaSource(
  id: self::PLUGIN_ID,
  label: new TranslatableMarkup("Speech synthesis"),
  allowed_field_types: ['entity_reference'],
  default_thumbnail_filename: "audio.png"
)]
class SynthesisTask extends MediaSourceBase {

  /**
   * The plugin ID.
   *
   * @var string
   */
  public const PLUGIN_ID = 'polly_synthesis_task';

  /**
   * {@inheritdoc}
   */
  protected function createSourceFieldStorage() {
    return parent::createSourceFieldStorage()
      ->setSetting('target_type', 'polly_synthesis_task');
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, string|\Stringable>
   */
  public function getMetadataAttributes() {
    return [];
  }

  /**
   * Gets the synthesis task from a media item.
   */
  public function getTask(MediaInterface $media): ?SynthesisTaskInterface {
    // @phpstan-ignore return.type
    return $media->get($this->configuration['source_field'])->entity;
  }

}
