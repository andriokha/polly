<?php

declare(strict_types=1);

namespace Drupal\Tests\polly_synthesis_task\Kernel;

use Aws\Result;
use Drupal\Core\Entity\EntityInterface;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\polly\SynthesisTask\TaskStatus;
use Drupal\polly_synthesis_task\Hook\Cron;
use Drupal\polly_synthesis_task\Plugin\QueueWorker\PollyCronFinalize;
use Prophecy\Argument;

/**
 * Tests updating task statuses on cron.
 *
 * @group polly_synthesis_task
 */
class CronTest extends PollySynthesisTaskKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('polly_synthesis_task');
  }

  /**
   * Creates test media associated with a synthesis task.
   *
   * @param string $bundle
   *   The media bundle.
   * @param array $task_values
   *   Optional values for the new synthesis task.
   * @param array $media_values
   *   Optional values for the new media entity.
   */
  protected function createPollyMedia(string $bundle, array $task_values = [], array $media_values = []): MediaInterface {
    return Media::create($media_values + [
      'status' => 0,
      'bundle' => $bundle,
      'name' => $this->randomString(),
      'field_media_polly' => json_encode($task_values + $this->getSynthesisTaskPayload()),
    ]);
  }

  /**
   * Tests finalizing on cron.
   */
  public function testCron(): void {
    // Use low batch sizes to ensure we're testing with multiple batches.
    $this->setSetting(Cron::SETTINGS_QUERY_BATCH_SIZE, 3);
    $this->setSetting(Cron::SETTINGS_QUEUE_BATCH_SIZE, 2);

    // Create four tasks in Drupal that won't be in the API feed.
    for ($i = 0; $i < 4; $i++) {
      $payload = $this->getSynthesisTaskPayload();
      $task = $this->createFromPayload($payload);
      $task->save();
      $exist_locally[] = $task;
    }

    // Create four tasks that exist on the API but not locally.
    for ($i = 0; $i < 2; $i++) {
      $only_api[] = $this->getSynthesisTaskPayload();
    }
    for ($i = 0; $i < 2; $i++) {
      $only_api[] =  ['TaskStatus' => 'inProgress'] + $this->getSynthesisTaskPayload();
    }

    // Create four tasks that are scheduled locally but completed in the API
    // feed.
    for ($i = 0; $i < 4; $i++) {
      $payload = $this->getSynthesisTaskPayload();
      $task = $this->createFromPayload($payload);
      $task->save();
      $completed[] = $task;
      $payload['TaskStatus'] = 'completed';
      $completed_api[] = $payload;
    }

    // Create four tasks that are scheduled locally but failed in the API feed.
    for ($i = 0; $i < 4; $i++) {
      $payload = $this->getSynthesisTaskPayload();
      $task = $this->createFromPayload($payload);
      $task->save();
      $failed[] = $task;
      $payload['TaskStatus'] = 'failed';
      $failed_api[] = $payload;
    }

    // Create the first page of results, with 2 items from each group.
    $page_1_api = [
      ...array_slice($completed_api, 0, 2),
      ...array_slice($only_api, 0, 2),
      ...array_slice($failed_api, 0, 2),
    ];
    // Create the last page of results, with 2 items from each group.
    $page_2_api = [
      ...array_slice($completed_api, 2, 2),
      ...array_slice($only_api, 2, 2),
      ...array_slice($failed_api, 2, 2),
    ];

    $this->pollyClient->getPaginator('ListSpeechSynthesisTasks')
      ->willReturn([
        new Result(['SynthesisTasks' => $page_1_api]),
        new Result(['SynthesisTasks' => $page_2_api]),
      ]);

    $logger = $this->loggers['polly_synthesis_task'];

    $matches_regex = fn (string $regex): callable
      => fn (string|\Stringable $message): bool
      => (bool) preg_match($regex, (string) $message);

    // Cron will log about the queue workers created.
    $logger->notice(Argument::that($matches_regex('/queue workers.*failed/')))
      ->shouldBeCalledTimes(1);
    $logger->notice(Argument::that($matches_regex('/queue workers.*completed/')))
      ->shouldBeCalledTimes(1);
    // The queue workers will log about the updates.
    $logger->notice(Argument::any(), Argument::containing('completed'))->shouldBeCalledTimes(2);
    $logger->notice(Argument::any(), Argument::containing('failed'))->shouldBeCalledTimes(2);

    $cron = new Cron(
      $this->clientFactory->reveal(),
      $this->container->get('entity_type.manager'),
      $logger->reveal(),
      $this->container->get('queue'),
      $this->container->get('datetime.time'),
      $this->container->get('string_translation'),
    );

    // Run cron to populate the queues.
    $cron->cron();

    // Process the queue items.
    $queue_worker = $this->container->get('plugin.manager.queue_worker')
      ->createInstance(PollyCronFinalize::PLUGIN_ID);
    assert($queue_worker instanceof PollyCronFinalize);
    $queue = $this->container->get('queue')
      ->get(PollyCronFinalize::PLUGIN_ID, TRUE);
    $this->assertSame(4, $queue->numberOfItems());
    while ($item = $queue->claimItem()) {
      /** @var object{data: \Drupal\polly_synthesis_task\Plugin\QueueWorker\PollyCronFinalizeItem} $item */
      $this->assertCount(2, $item->data->taskIds);
      $queue_worker->processItem($item->data);
    }

    // Verify the entities have been updated as expected.
    foreach (array_map($this->loadUnchanged(...), $exist_locally) as $task) {
      $this->assertSame(TaskStatus::Scheduled, $task->getStatus());
    }
    foreach (array_map($this->loadUnchanged(...), $completed) as $task) {
      $this->assertSame(TaskStatus::Completed, $task->getStatus());
    }
    foreach (array_map($this->loadUnchanged(...),$failed) as $task) {
      $this->assertSame(TaskStatus::Failed, $task->getStatus());
    }
  }

  /**
   * Returns a version of the entity with the latest values from the database.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity to load.
   */
  protected function loadUnchanged(EntityInterface $entity) {
    return $this->container->get('entity_type.manager')
      ->getStorage($entity->getEntityTypeId())
      ->loadUnchanged($entity->id());
  }

}
