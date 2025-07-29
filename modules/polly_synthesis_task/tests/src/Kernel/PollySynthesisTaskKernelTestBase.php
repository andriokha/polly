<?php

declare(strict_types=1);

namespace Drupal\Tests\polly_synthesis_task\Kernel;

use Drupal\Tests\polly\Kernel\PollyKernelTestBase;
use Drupal\Tests\polly_synthesis_task\Traits\SynthesisTaskEntityTestTrait;

/**
 * Provides a test base for polly_synthesis_task kernel tests.
 */
class PollySynthesisTaskKernelTestBase extends PollyKernelTestBase {

  use SynthesisTaskEntityTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'views',
    'filter',
    'options',
    'polly_synthesis_task',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->loggers['polly_synthesis_task'] = $this->prophesizeLogger('polly_synthesis_task');

    $this->installEntitySchema('view');
    $this->installConfig('filter');
    $this->installConfig('options');
    $this->installConfig('link');
    $this->installConfig('views');

    $this->installEntitySchema('polly_synthesis_task');
    $this->installConfig('polly_synthesis_task');
  }

}
