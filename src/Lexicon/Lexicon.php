<?php

declare(strict_types=1);

namespace Drupal\polly\Lexicon;

/**
 * Provides data for a single lexicon.
 */
final class Lexicon {

  /**
   * Creates the lexicon.
   *
   * @param string $name
   *   The lexicon name.
   * @param string $languageCode
   *   The lexicon language code; it can be just a language, eg. 'en', or a
   *   language with country, eg. 'en-US'.
   */
  public function __construct(
    protected readonly string $name,
    protected readonly string $languageCode,
  ) {}

  /**
   * Gets the lexicon name.
   */
  public function getName(): string {
    return $this->name;
  }

  /**
   * Gets the lexicon language code.
   */
  public function getLanguageCode(): string {
    return $this->languageCode;
  }

}
