<?php

namespace Drupal\polly_synthesis_task\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\polly\SynthesisTask\TaskStatus;

/**
 * Interface for Synthesis Task entities.
 *
 * @see https://docs.aws.amazon.com/polly/latest/dg/API_SynthesisTask.html
 */
interface SynthesisTaskInterface extends ContentEntityInterface, EntityChangedInterface {

  /**
   * Gets the remote task ID.
   */
  public function getTaskId(): ?string;

  /**
   * Gets the task status.
   */
  public function getStatus(): TaskStatus;

  /**
   * Sets the task status.
   */
  public function setStatus(TaskStatus $status): void;

  /**
   * Gets the output URI.
   */
  public function getOutputUri(): string;

  /**
   * Gets the output format.
   */
  public function getOutputFormat(): string;

  /**
   * Gets the output mimetype.
   */
  public function getOutputMimeType(): string;

}
