<?php

declare(strict_types=1);

namespace Drupal\polly\Event;

/**
 * Provides an event to alter the detected language.
 *
 * This should only be necessary if Drupal has incorrect language details about
 * content.
 *
 * @todo It probably makes sense to use this prior to despatching a
 *   GetVoiceEevent.
 */
class GetLanguageEvent {

  /**
   * Creates the event.
   *
   * @param string $langcode
   * @param array $context
   */
  public function __construct(
    public string $langcode,
    public array $context,
  ) {}

}
