<?php

declare(strict_types=1);

namespace Drupal\polly_media;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\media\Entity\Media;
use Drupal\media\Entity\MediaType;
use Drupal\media\MediaInterface;
use Drupal\polly_media\Plugin\media\Source\SynthesisTask;
use Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface;
use Drupal\polly_synthesis_task\TaskFactory;

/**
 * Creates media entities via speech synthesis tasks.
 */
class TaskMediaFactory {

  /**
   * Creates the factory.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\polly_synthesis_task\TaskFactory $factory
   *   The synthesis task factory.
   */
  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly TaskFactory $factory,
  ) {}

  /**
   * Creates a task and wraps it in a media entity.
   *
   * @param string $text
   *   The text to synthesize.
   * @param string $bundle
   *   The media bundle to create.
   * @param string|null $langcode
   *   The short or long langcode; defaults to the current site language.
   * @param string|null $gender
   *   The gender preference, if any: 'Male' or 'Female'.
   * @param array<mixed> $options
   *   Additional request options.
   * @param array<mixed> $context
   *   The context array.
   *
   * @throws \RuntimeException
   *   If the client can't be found
   * @throws \Aws\Exception\AwsException
   *   On API error.
   */
  public function textToMedia(string $text, string $bundle, ?string $langcode = NULL, ?string $gender = NULL, array $options = [], array $context = []): MediaInterface {
    $task = $this->factory->textToTask($text, $langcode, $gender, $options, $context);
    $media = $this->createMedia($bundle, $task);
    $media->save();
    return $media;
  }

  /**
   * Creates a task synthesizing the entity and wraps it in a media entity.
   *
   * @param EntityInterface $entity
   *   The HTML to synthesize.
   * @param string $view_mode
   *   The view mode.
   * @param string|null $langcode
   *   The short or long langcode; defaults to the current site language.
   * @param string|null $gender
   *   The gender preference, if any: 'Male' or 'Female'.
   * @param array<mixed> $options
   *   Additional request options.
   * @param array<mixed> $context
   *   The context array.
   *
   * @throws \RuntimeException
   *   If the client can't be found
   * @throws \Aws\Exception\AwsException
   *   On API error.
   */
  public function entityToMedia(EntityInterface $entity, string $view_mode, string $media_bundle, ?string $langcode = NULL, ?string $gender = NULL, array $options = [], array $context = []): MediaInterface {
    $task = $this->factory->entityToTask($entity, $view_mode, $langcode, $gender, $options, $context);
    $media = $this->createMedia($media_bundle, $task);
    $media->save();
    return $media;
  }

  /**
   * Creates a media entity using the synthesis task source.
   *
   * @param string $bundle
   *   The media bundle.
   * @param \Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface $task
   *   The synthesis task.
   */
  protected function createMedia(string $bundle, SynthesisTaskInterface $task): MediaInterface {
    assert(MediaType::load($bundle)?->getSource()->getPluginId() === SynthesisTask::PLUGIN_ID);
    return Media::create([
      'bundle' => $bundle,
      'field_media_' . SynthesisTask::PLUGIN_ID => $task,
    ]);
  }

}
