<?php

namespace Drupal\polly\Event;

use Drupal\Component\EventDispatcher\Event;

final class OptionsEvent extends Event {

  /**
   * Creates the event.
   *
   * @param array $options
   *   The request options.
   * @param array $context
   *   A context array.
   */
  public function __construct(
    public array $options,
    public readonly array $context = [],
  ) {}

}
