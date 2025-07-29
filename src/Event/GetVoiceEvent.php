<?php

declare(strict_types=1);

namespace Drupal\polly\Event;

use Drupal\Component\EventDispatcher\Event;
use Drupal\polly\Voice\VoiceEngine;

/**
 * Provides an opportunity to alter the selected voice.
 *
 * Either modify the parameters used to query the voice, or directly set the
 * voice ID.
 */
class GetVoiceEvent extends Event {

  public ?string $voiceId = NULL;

  /**
   * Creates the event.
   *
   * @param \Drupal\polly\Voice\VoiceEngine $engine
   *   The voice engine.
   * @param string|null $gender
   *   The gender preference, if any.
   * @param string|null $langcode
   *   The langcode preference, if any. It can be long or short.
   */
  public function __construct(
    public VoiceEngine $engine,
    public ?string $gender,
    public ?string $langcode,
    public array $context,
  ) {}

}
