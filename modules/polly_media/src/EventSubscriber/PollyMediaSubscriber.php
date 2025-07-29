<?php

declare(strict_types=1);

namespace Drupal\polly_media\EventSubscriber;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\polly_media\Plugin\media\Source\SynthesisTask;
use Drupal\polly_synthesis_task\Event\SynthesisTaskFinalizeEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use function \iter\func\method;

/**
 * Publishes media when an associated synthesis task is completed.
 */
final class PollyMediaSubscriber implements EventSubscriberInterface {

  /**
   * Constructs a PollyMediaSubscriber object.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Publishes media when an associated synthesis task is completed.
   */
  public function onFinalizeTasks(SynthesisTaskFinalizeEvent $event): void {
    $task_ids = array_map(method('id'), $event->getCompleted());
    $storage = $this->entityTypeManager->getStorage('media');
    $media_ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('field_media_' . SynthesisTask::PLUGIN_ID, $task_ids, 'IN')
      ->condition('status', FALSE)
      ->execute();
    if ($media_ids) {
      foreach ($storage->loadMultiple($media_ids) as $media) {
        $media->setPublished()
          ->save();
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      SynthesisTaskFinalizeEvent::class => ['onFinalizeTasks'],
    ];
  }

}
