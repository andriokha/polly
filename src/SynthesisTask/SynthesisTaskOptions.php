<?php

declare(strict_types=1);

namespace Drupal\polly\SynthesisTask;

use Drupal\polly\Synthesis\SynthesisOptions;

/**
 * Sets synthesis task API call options based on arguments and configuration.
 */
class SynthesisTaskOptions extends SynthesisOptions {

  /**
   * {@inheritdoc}
   */
  protected function getDefaults(): array {
    /** @var array{s3_bucket: string, s3_key_prefix: string} $defaults */
    $defaults = $this->getConfig()->get('defaults');
    $map = [
      'OutputS3BucketName' => 's3_bucket',
      'OutputS3KeyPrefix' => 's3_key_prefix',
    ];

    return array_map(fn (string $key): string => $defaults[$key], $map) + parent::getDefaults();
  }

}
