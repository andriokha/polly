<?php

declare(strict_types=1);

namespace Drupal\polly_synthesis_task\Plugin\QueueWorker;

use Drupal\polly\SynthesisTask\TaskStatus;

/**
 * Provides data for the PollyCronFinalize queue worker.
 *
 * @see \Drupal\polly_synthesis_task\Plugin\QueueWorker\PollyCronFinalize
 */
final class PollyCronFinalizeItem {

  /**
   * Creates the item.
   *
   * @param TaskStatus $status
   *   The status the tasks will be moved to.
   * @param list<string> $taskIds
   *   An array of task IDs.
   */
  public function __construct(
    public readonly TaskStatus $status,
    public readonly array $taskIds,
  ) {}

}
