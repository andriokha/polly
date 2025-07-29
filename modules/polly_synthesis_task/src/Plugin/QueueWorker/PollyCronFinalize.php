<?php

declare(strict_types=1);

namespace Drupal\polly_synthesis_task\Plugin\QueueWorker;

use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\polly\SynthesisTask\TaskStatus;
use Drupal\polly_synthesis_task\Entity\SynthesisTask;
use Drupal\polly_synthesis_task\Event\SynthesisTaskFinalizeEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Provides a queue worker that updates the status of task entities.
 */
#[QueueWorker(
  id: self::PLUGIN_ID,
  title: new TranslatableMarkup('Polly Media Cron Finalize'),
  cron: [
    'time' => '30',
  ],
)]
class PollyCronFinalize extends QueueWorkerBase implements ContainerFactoryPluginInterface {

  /**
   * The plugin ID.
   *
   * @var string
   */
  public const PLUGIN_ID = 'polly_synthesis_task_cron_finalize';

  /**
   * Creates the queue worker.
   *
   * @param array $configuration
   *   The configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   * @param \Symfony\Component\EventDispatcher\EventDispatcherInterface $dispatcher
   *   The event dispatcher.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger.
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected readonly EventDispatcherInterface $dispatcher,
    protected readonly LoggerInterface $logger,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('event_dispatcher'),
      $container->get('logger.channel.polly_synthesis_task'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function processItem($data): void {
    assert($data instanceof PollyCronFinalizeItem);
    $updated = [];
    foreach(SynthesisTask::loadMultiple($data->taskIds) as $task) {
      if ($task->getStatus() !== $data->status) {
        $updated[] = $task;
        $task->setStatus($data->status);
        $task->save();
      }
    }

    if ($updated) {
      $event = new SynthesisTaskFinalizeEvent($updated);
      $this->dispatcher->dispatch($event);
    }

    $context = [
      '@count' => count($updated),
      '@status' => $data->status->value,
    ];
    $this->logger->notice("Updated @count Polly speech synthesis tasks to the '@status' status.", $context);
  }

}
