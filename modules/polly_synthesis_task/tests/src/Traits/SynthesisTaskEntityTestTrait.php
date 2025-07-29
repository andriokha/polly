<?php

declare(strict_types=1);

namespace Drupal\Tests\polly_synthesis_task\Traits;

use Drupal\polly_synthesis_task\Entity\SynthesisTask;
use Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface;
use Drupal\Tests\polly\Traits\SynthesisTaskTestTrait;

/**
 * Supports testing synthesis tasks.
 */
trait SynthesisTaskEntityTestTrait {

  use SynthesisTaskTestTrait;

  /**
   * Create a test synthesis task with a faked request hash.
   *
   * @param array $payload
   *
   * @return \Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface
   */
  protected function createFromPayload(array $payload): SynthesisTaskInterface {
    $hash = hash('sha256', json_encode($payload));
    $hashes = [
      'request' => $hash,
      'content' => $hash,
    ];
    return SynthesisTask::createFromPayload($payload, $hashes);
  }

  /**
   * @param int $count
   *
   * @return list<SynthesisTaskInterface>
   */
  protected function createSynthesisTasks(int $count): array {
    return array_map($this->createFromPayload(...), $this->getSynthesisTaskPayloads($count));
  }


}
