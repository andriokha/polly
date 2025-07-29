<?php

declare(strict_types=1);

namespace Drupal\polly_synthesis_task\Plugin\Field\FieldFormatter;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItemInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\polly\SynthesisTask\TaskStatus;
use Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use function Aws\map;
use function iter\toArray;

/**
 * Provides a base for Polly audio formatters.
 *
 * @extends \Drupal\Core\Field\FormatterBase<\Drupal\Core\Field\EntityReferenceFieldItemListInterface>
 */
abstract class PollyAudioFormatterBase extends FormatterBase {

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
   * @param string $langcode
   * @param \Drupal\Core\Field\EntityReferenceFieldItemListInterface<\Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface> $items
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    return toArray(map($items, function (EntityReferenceItemInterface $item): array {
      $task = $item->entity;
      assert($task instanceof SynthesisTaskInterface);
      if ($task->getStatus() !== TaskStatus::Completed) {
        return $this->viewNotCompleted($task);
      }
      else {
        return $this->viewCompleted($task);
      }
    }));
  }

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(FieldDefinitionInterface $field_definition): bool {
    return $field_definition->getSetting('target_type') === 'polly_synthesis_task';
  }

}
