<?php

declare(strict_types=1);

namespace Drupal\polly_synthesis_task\Event;

use Drupal\Component\EventDispatcher\Event;
use Drupal\polly\SynthesisTask\TaskStatus;
use Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface;

/**
 * Provides an event thrown when a batch of synthesis tasks are finalized.
 *
 * It's triggered immediately after a task moves into either the completed or
 * failed status.
 */
final class SynthesisTaskFinalizeEvent extends Event {

  /**
   * Creates the event.
   *
   * @param \Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface[] $tasks
   *   The tasks that are now either completed or failed.
   */
  public function __construct(
    public readonly array $tasks,
  ) {}

  /**
   * Gets the completed tasks.
   *
   * @return list<\Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface>
   *   The tasks.
   */
  public function getCompleted(): array {
    return array_filter($this->tasks, $this->statusIs(TaskStatus::Completed));
  }

  /**
   * Gets the failed tasks.
   *
   * @return list<\Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface>
   *   The tasks.
   */
  public function getFailed(): array {
    return array_filter($this->tasks, $this->statusIs(TaskStatus::Failed));
  }

  /**
   * Returns a callable to check a task status.
   *
   * @param \Drupal\polly\SynthesisTask\TaskStatus $status
   *   The status to check against.
   *
   * @return callable(\Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface): bool
   *   The callback.
   */
  protected function statusIs(TaskStatus $status): callable {
    return fn(SynthesisTaskInterface $task): bool => $task->getStatus() === $status;
  }

}
