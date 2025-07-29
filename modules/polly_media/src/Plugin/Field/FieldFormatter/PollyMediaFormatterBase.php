<?php

declare(strict_types=1);

namespace Drupal\polly_media\Plugin\Field\FieldFormatter;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\Session\AccountInterface;
use Drupal\media\MediaInterface;
use Drupal\polly\SynthesisTask\TaskStatus;
use Drupal\polly_media\Plugin\media\Source\SynthesisTask;
use Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a base for Polly media formatters.
 *
 * @extends \Drupal\Core\Field\FormatterBase<\Drupal\Core\Field\EntityReferenceFieldItemListInterface>
 */
abstract class PollyMediaFormatterBase extends FormatterBase {

  protected AccountInterface $account;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $formatter = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $formatter->account = $container->get('current_user');
    return $formatter;
  }

  /**
   * Returns the render array for a task that is completed.
   *
   * @param \Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface $task
   *   The task.
   *
   * @return mixed[]
   *   The render array.
   */
  abstract protected function viewCompleted(SynthesisTaskInterface $task): array;

  /**
   * Returns the render array for a task that isn't completed.
   *
   * It might be yet to finish or it might've failed.
   *
   * @param \Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface $task
   *   The task that's not finished.
   *
   * @return mixed[]
   *   The render array.
   */
  public function viewNotCompleted(SynthesisTaskInterface $task): array {
    $cacheability = CacheableMetadata::createFromObject($task);
    $cacheability->addCacheContexts(['user.permissions']);
    $element = [];
    $cacheability->applyTo($element);
    if ($this->account->hasPermission('view polly speech synthesis task status')) {
      // @todo Add a template and make this look nicer.
      $element['#plain_text'] = $this->t("Speech synthesis: @status", ['@status' => $task->getStatus()->value]);
    }
    return $element;
  }

  /**
   * {@inheritdoc}
   *
   * @param \Drupal\Core\Field\EntityReferenceFieldItemListInterface<\Drupal\media\MediaInterface> $items
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $elements = [];

    $entity = $items->getEntity();
    assert($entity instanceof MediaInterface);

    // It's possible the task was deleted.
    $task = $this->getTask($entity);
    if (!$task) {
      return $elements;
    }

    if ($task->getStatus() !== TaskStatus::Completed) {
      $build = $this->viewNotCompleted($task);
    }
    else {
      $build = $this->viewCompleted($task);
    }
    return [$build];
  }

  /**
   * Returns a task from a media entity.
   *
   * @param \Drupal\media\MediaInterface $media
   *   The media entity.
   *
   * @return \Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface|null
   *   The task, or NULL.
   */
  protected function getTask(MediaInterface $media): ?SynthesisTaskInterface {
    $source = $media->getSource();
    assert($source instanceof SynthesisTask);
    return $source->getTask($media);
  }

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(FieldDefinitionInterface $field_definition): bool {
    return $field_definition->getSetting('target_type') === 'polly_synthesis_task';
  }

}
