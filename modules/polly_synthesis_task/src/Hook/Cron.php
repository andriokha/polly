<?php

declare(strict_types=1);

namespace Drupal\polly_synthesis_task\Hook;

use Aws\Polly\PollyClient;
use Drupal\aws\AwsClientFactoryInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\Site\Settings;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\polly\SynthesisTask\TaskStatus;
use Drupal\polly_synthesis_task\Entity\Handler\SynthesisTaskStorage;
use Drupal\polly_synthesis_task\Plugin\QueueWorker\PollyCronFinalize;
use Drupal\polly_synthesis_task\Plugin\QueueWorker\PollyCronFinalizeItem;
use Drupal\polly\Utility\SendToIterable;
use Psr\Log\LoggerInterface;
use function iter\chunk;
use function iter\filter;
use function iter\flatten;
use function iter\func\index;
use function iter\map;

/**
 * Contains hook implementations for the Polly module.
 */
class Cron {

  use StringTranslationTrait;

  /**
   * The settings key for the number of tasks to query IDs for at once.
   */
  public const string SETTINGS_QUERY_BATCH_SIZE = 'polly_media_query_batch_size';

  /**
   * The settings key for the number of entities to process in a queue item.
   */
  public const string SETTINGS_QUEUE_BATCH_SIZE = 'polly_media_queue_batch_size';

  /**
   * Creates a Cron instance.
   *
   * @param \Drupal\aws\AwsClientFactoryInterface $clientFactory
   *   The AWS client factory.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger channel service.
   * @param \Drupal\Core\Queue\QueueFactory $queue
   *   The queue factory.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\Core\StringTranslation\TranslationManager $string_translation
   *   The string translation service.
   */
  public function __construct(
    protected readonly AwsClientFactoryInterface $clientFactory,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly LoggerInterface $logger,
    protected readonly QueueFactory $queue,
    protected readonly TimeInterface $time,
    TranslationInterface $string_translation,
  ) {
    $this->setStringTranslation($string_translation);
  }

  /**
   * Returns synthesis tasks from the API.
   *
   * @throws \Aws\Exception\AwsException
   *   On API error.
   */
  protected function getTasks(): \Generator {
    $polly = $this->clientFactory->getClient('polly');
    if (!$polly) {
      $this->logger->error("Error trying to update synthesis task statuses: unable to get Polly client.");
      return;
    }
    assert($polly instanceof PollyClient);
    $pages = $polly->getPaginator('ListSpeechSynthesisTasks');
    foreach ($pages as $page) {
      yield from $page->get('SynthesisTasks');
    }
  }

  /**
   * Implements hook_cron().
   */
  #[Hook('cron')]
  public function cron(): void {

    $finished = [
      TaskStatus::Completed->value,
      TaskStatus::Failed->value,
    ];

    // The SpeechSynthesisTask object is available for 72 hours after starting
    // the asynchronous synthesis task.
    // @see https://docs.aws.amazon.com/polly/latest/dg/API_StartSpeechSynthesisTask.html
    $max_age = 72 * 60 * 60;

    // Don't query the API if we don't have any entities that need finalizing.
    $needs_updating = (bool) $this->entityTypeManager->getStorage('polly_synthesis_task')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', $finished, 'NOT IN')
      ->condition('created', $this->time->getRequestTime() - $max_age, '>')
      ->range(0, 1)
      ->count()
      ->execute();
    if (!$needs_updating) {
      return;
    }

    $queue = $this->queue->get(PollyCronFinalize::PLUGIN_ID, TRUE);

    $tasks = $this->getTasks();
    if (!$tasks->valid()) {
      return;
    }

    $status_in = fn (array $arguments): callable
      => fn(array $task): bool
      => in_array($task['TaskStatus'], $arguments, TRUE);

    $tasks = filter($status_in($finished), $tasks);

    $unfinished = [
      TaskStatus::Scheduled,
      TaskStatus::InProgress,
    ];
    $storage = $this->entityTypeManager->getStorage('polly_synthesis_task');
    assert($storage instanceof SynthesisTaskStorage);
    $get_unfinished_drupal_ids = fn (array $task_ids) => $storage->getDrupalIdsFromTaskIds($task_ids, $unfinished);

    // The queue builders set up a pipeline for creating queue workers. There
    // are two builders, one for each status.
    $queue_builders = array_map(fn (string $status): SendToIterable =>
      new SendToIterable(function ($items) use ($queue, $finished, $status, $get_unfinished_drupal_ids): array {
        $queue_batch_size = Settings::get(static::SETTINGS_QUEUE_BATCH_SIZE, NULL);
        $queue_batch_size ??= Settings::get('entity_update_batch_size', 50);

        // Extract the task ID.
        $items = map(index('TaskId'), $items);
        // Chunk the task IDs up for querying against the DB.
        $items = chunk($items, Settings::get(static::SETTINGS_QUERY_BATCH_SIZE, 500));
        // Convert a batch of remote task IDs to a batch of task entity IDs,
        // excluding any results that are already completed or failed.
        $items = map($get_unfinished_drupal_ids, $items);
        // Flatten the batches into a stream of media IDs.
        $items = flatten($items);
        // Chunk the media IDs up for the queue worker.
        $items = chunk($items, $queue_batch_size);
        // Create the queue items.
        $count = array_combine([...$finished, 'queue_failed'], array_fill(0, 3, 0));
        foreach ($items as $ids_batch) {
          if ($queue->createItem(new PollyCronFinalizeItem(TaskStatus::from($status), $ids_batch)) !== FALSE) {
            $count[$status] += count($ids_batch);
          }
          else {
            $count['queue_failed']++;
          }
        }
        return $count;
      }),
      // Build one for each status and key it by status.
      array_combine($finished, $finished)
    );

    // Send each task to the appropriate queue.
    foreach ($tasks as $task) {
      $queue_builders[$task['TaskStatus']]->send($task);
    }

    $queue_failed = 0;
    foreach ($queue_builders as $status => $queue_builder) {
      // Flush any remaining items.
      $count = $queue_builder->complete();
      // Parse the results back from the builder.
      if ($count[$status]) {
        $message = $this->formatPlural(
          $count[$status],
          "Created queue workers to update @count Polly media item to the '@status' task status.",
          "Created queue workers to update @count Polly media items to the '@status' task status.",
          ['@status' => $status]
        );
        $this->logger->notice($message);
      }
      $queue_failed += $count['queue_failed'];
    }
    if ($queue_failed) {
      $message = $this->formatPlural(
        $count['queue_failed'],
        "Failed to create @count queue worker to process Polly media.",
        "Failed to create @count queue workers to process Polly media.",
      );
      $this->logger->error($message);
    }
  }

}
