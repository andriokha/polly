<?php

declare(strict_types=1);

namespace Drupal\polly_synthesis_task\Entity\Handler;

use Drupal\Core\Entity\Sql\SqlEntityStorageInterface;
use Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface;

/**
 * Handles synthesis task storage.
 */
interface SynthesisTaskStorageInterface extends SqlEntityStorageInterface {

  /**
   * Loads a task based on its request hash.
   *
   * @param string $hash
   *   The hash.
   */
  public function loadByRequestHash(string $hash): ?SynthesisTaskInterface;

  /**
   * Returns the Drupal entity IDs for tasks from their remote task IDs.
   *
   * Note that it doesn't return a mapping, it simply returns a batch of entity
   * IDs.
   *
   * @param list<string> $task_ids
   *   An array of task IDs.
   * @param list<\Drupal\polly\SynthesisTask\TaskStatus> $statuses
   *   An array of statuses to filter by.
   *
   * @return list<string>
   *   An array of Drupal IDs.
   */
  public function getDrupalIdsFromTaskIds(array $task_ids, array $statuses = []): array;


}
