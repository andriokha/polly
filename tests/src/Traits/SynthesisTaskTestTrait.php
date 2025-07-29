<?php

declare(strict_types=1);

namespace Drupal\Tests\polly\Traits;

use Drupal\Component\Uuid\Php;

/**
 * Provides helper methods for testing synthesis tasks.
 */
trait SynthesisTaskTestTrait {

  protected function getSynthesisTaskPayload(): array {
    $uuid = (new Php())->generate();
    return [
      'Engine' => "standard",
      'TaskId' => $uuid,
      'TaskStatus' => "scheduled",
      'OutputUri' => "https://s3.us-east-1.amazonaws.com/bucket/prefix/file.$uuid.mp3",
      'CreationTime' => time() + 0.123,
      'RequestCharacters' => 45,
      'OutputFormat' => "mp3",
      'TextType' => "text",
      'VoiceId' => "Matthew"
    ];
  }

  protected function getSynthesisTaskPayloads(int $count): array {
    assert($count > 0);
    for ($i = 0; $i < $count; $i++) {
      $payloads[] = $this->getSynthesisTaskPayload();
    }
    return $payloads;
  }


}
