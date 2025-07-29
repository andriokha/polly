<?php

declare(strict_types=1);

namespace Drupal\polly\Voice;

use function iter\any;

/**
 * Contains all the data for an Amazon Polly voice.
 *
 * @see https://docs.aws.amazon.com/polly/latest/dg/API_Voice.html
 */
final class Voice {

  /**
   * The gender.
   *
   * @var lowercase-string
   *
   * @todo Make enum for gender.
   */
  protected readonly string $gender;

  /**
   * The voice ID.
   */
  protected readonly string $id;

  /**
   * The main language code.
   */
  protected readonly string $languageCode;

  /**
   * Additional language codes for multilingual voices.
   *
   * @var list<string>
   */
  protected readonly array $additionalLanguageCodes;

  /**
   * @var list<\Drupal\polly\Voice\VoiceEngine>
   */
  protected readonly array $supportedEngines;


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
   * @return string
   */
  public function getId(): string {
    return $this->id;
  }

  public function getGender(): string {
    return $this->gender;
  }

  public function getAllLanguageCodes(): array {
    return [$this->languageCode, ...$this->additionalLanguageCodes];
  }

  public function getSupportedEngines(): array {
    return $this->supportedEngines;
  }

  public function supportsEngine(VoiceEngine $engine): bool {
    return in_array($engine, $this->supportedEngines, TRUE);
  }

  public function supportsLanguage(string $langcode): bool {
    $match_langcode = fn (string $check_langcode): bool
      => str_starts_with($check_langcode, $langcode);
    return any($match_langcode, $this->getAllLanguageCodes());
  }

}
