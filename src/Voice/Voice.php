<?php

declare(strict_types=1);

namespace Drupal\polly\Voice;

use function iter\any;

/**
 * Contains all the data for an Amazon Polly voice.
 *
 * @see https://docs.aws.amazon.com/polly/latest/dg/API_Voice.html
 *
 * @phpstan-type ApiVoice array{AdditionalLanguageCodes?: non-empty-list<non-empty-string>, Gender: non-empty-string, Id: non-empty-string, LanguageCode: non-empty-string, LanguageName: non-empty-string, Name: string, SupportedEngines: non-empty-list<non-empty-string>}
 */
final class Voice {

  /**
   * The gender.
   *
   * @var non-empty-string
   *
   * @todo Make enum for gender.
   */
  protected readonly string $gender;

  /**
   * The voice ID.
   *
   * @var non-empty-string
   */
  protected readonly string $id;

  /**
   * The main language code.
   *
   * @var non-empty-string
   */
  protected readonly string $languageCode;

  /**
   * Additional language codes for multilingual voices.
   *
   * @var non-empty-list<non-empty-string>
   */
  protected readonly array $additionalLanguageCodes;

  /**
   * @var non-empty-list<\Drupal\polly\Voice\VoiceEngine>
   */
  protected readonly array $supportedEngines;

  /**
   * Creates the voice object.
   *
   * @param ApiVoice $voice
   *   The voice array as returned from the API.
   */
  public function __construct(
    array $voice
  ) {
    $this->gender = strtolower($voice['Gender']);
    $this->id = $voice['Id'];
    $this->languageCode = $voice['LanguageCode'];
    $this->supportedEngines = array_map(VoiceEngine::from(...), $voice['SupportedEngines']);
    $this->additionalLanguageCodes = $voice['AdditionalLanguageCodes'] ?? [];
  }

  /**
   * Gets the voice ID (also the human readable name).
   *
   * @return non-empty-string
   */
  public function getId(): string {
    return $this->id;
  }

  /**
   * Gets the voice gender.
   *
   * @return non-empty-string
   */
  public function getGender(): string {
    return $this->gender;
  }

  public function getPrimaryLanguageCode(): string {
    return $this->languageCode;
  }

  /**
   * Gets all the lanuage codes supported by the voice.
   *
   * @return non-empty-list<string>
   */
  public function getAllLanguageCodes(): array {
    return [$this->languageCode, ...$this->additionalLanguageCodes];
  }

  /**
   * Gets all the engines supported by the voice.
   *
   * @return non-empty-list<\Drupal\polly\Voice\VoiceEngine>
   */
  public function getSupportedEngines(): array {
    return $this->supportedEngines;
  }

  /**
   * Checks whether the voice is supported by the given engine.
   *
   * @param \Drupal\polly\Voice\VoiceEngine $engine
   *   The engine to check.
   */
  public function supportsEngine(VoiceEngine $engine): bool {
    return in_array($engine, $this->supportedEngines, TRUE);
  }

  /**
   * Checks whether a language is supported.
   *
   * It checks both main and additional languages.
   *
   * @param string $langcode
   *   The language to check; can be a long or short langcode.
   */
  public function supportsLanguage(string $langcode): bool {
    $match_langcode = fn (string $check_langcode): bool
      => str_starts_with($check_langcode, $langcode);
    return any($match_langcode, $this->getAllLanguageCodes());
  }

}
