<?php

declare(strict_types=1);

namespace Drupal\polly\Voice;

/**
 * Supports querying voices based on different criteria.
 *
 * In comments, 'long langcode' refers to language codes containing a country,
 * as typically (but not always) passed to Polly synthesis calls. They consist
 * of ISO language and country identifiers. For example 'en-US' or 'pt-BR'.
 */
interface VoiceManagerInterface {

  /**
   * Gets a voice by its ID.
   *
   * @param string $id
   *   The voice ID.
   *
   * @return \Drupal\polly\Voice\Voice
   *   The voice
   *
   * @throws \Drupal\polly\Exception\VoiceNotFoundException
   *   If the voice doesn't exist.
   * @throws \Aws\Exception\AwsException
   *   On AWS error.
   */
  public function getVoice(string $id): Voice;

  /**
   * Selects a voice ID for the given criteria.
   *
   * @param \Drupal\polly\Voice\VoiceEngine $engine
   *   The voice engine.
   * @param string|null $gender
   *   The preferred gender if any.
   * @param string|null $langcode
   *   The preferred langcode if any.
   * @param mixed[] $context
   *   The context array.
   *
   * @throws \Drupal\polly\Exception\VoiceNotFoundException
   *   If no matching voice is found.
   * @throws \Aws\Exception\AwsException
   *   On AWS error.
   */
  public function selectVoiceId(VoiceEngine $engine, ?string $gender = NULL, ?string $langcode = NULL, array $context = []): string;

  /**
   * Selects a voice based on the arguments.
   *
   * @param \Drupal\polly\Voice\VoiceEngine $engine
   *   The voice engine.
   * @param string|null $gender
   *   The preferred gender if any.
   * @param string|null $langcode
   *   The preferred langcode if any.
   * @param mixed[] $context
   *   The context array.
   *
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *    If there's no AWS client correctly configured.
   * @throws \Drupal\polly\Exception\VoiceNotFoundException
   *   If no matching voice is found.
   * @throws \Aws\Exception\AwsException
   *   On AWS error.
   */
  public function selectVoice(VoiceEngine $engine, ?string $gender = null, ?string $langcode = NULL, array $context = []): Voice;

  /**
   * Gets all voices that match the criteria.
   *
   * @param \Drupal\polly\Voice\VoiceEngine $engine
   *   The voice engine.
   * @param string|null $gender
   *   The preferred gender if any.
   * @param string|null $langcode
   *   The preferred langcode if any.
   *
   * @return array<string, \Drupal\polly\Voice\Voice>
   *   An associative array of voices keyed by ID.
   *
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *   If there's no AWS client correctly configured.
   * @throws \Aws\Exception\AwsException
   *   On AWS error.
   */
  public function selectVoices(VoiceEngine $engine, ?string $gender = NULL, ?string $langcode = NULL): array;

  /**
   * Gets the IDs of voices matching the criteria.
   *
   * @param \Drupal\polly\Voice\VoiceEngine $engine
   *   The voice engine.
   * @param string|null $gender
   *   The preferred gender if any.
   * @param string|null $langcode
   *   The preferred langcode if any.
   *
   * @return list<string>
   *   An indexed array of voice IDs.
   *
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *   If there's no AWS client correctly configured.
   * @throws \Aws\Exception\AwsException
   *   On AWS error.
   */
  public function selectVoiceIds(VoiceEngine $engine, ?string $gender = NULL, ?string $langcode = NULL): array ;

  /**
   * Gets all voices, optionally filtered by engine.
   *
   * @param ?\Drupal\polly\Voice\VoiceEngine $engine
   *   The engine to filter by.
   *
   * @return array<string, \Drupal\polly\Voice\Voice>
   *
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *   If there's no AWS client correctly configured.
   * @throws \Aws\Exception\AwsException
   *   On AWS error.
   */
  public function getVoices(?VoiceEngine $engine = NULL): array ;

  /**
   * Returns a list of all languages supported by Polly.
   *
   * @param \Drupal\polly\Voice\VoiceEngine|null $engine
   *   An optional engine to filter the results by.
   *
   * @return list<string>
   *   An indexed array of languages.
   *
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *   If there's no AWS client correctly configured.
   * @throws \Aws\Exception\AwsException
   *   On AWS error.
   */
  public function getAllLanguages(?VoiceEngine $engine = NULL): array;

  /**
   * Gets the preferred long langcode from a short one.
   *
   * @param \Drupal\polly\Voice\VoiceEngine $engine
   *   The engine being used.
   * @param string $short_langcode
   *   The short language code.
   *
   * @return string|null
   *   The long langcode if there's a preference; NULL otherwise.
   *
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *   If there's no AWS client correctly configured.
   * @throws \Aws\Exception\AwsException
   *   On AWS error.
   */
  public function getPreferredLongLangcode(VoiceEngine $engine, string $short_langcode): ?string;

  /**
   * Returns a list of all (usally long) language codes supported by Polly.
   *
   * @param \Drupal\polly\Voice\VoiceEngine|null $engine
   *   An optional engine to filter the results by.
   *
   * @return list<string>
   *   An indexed array of language codes.
   *
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *   If there's no AWS client correctly configured.
   * @throws \Aws\Exception\AwsException
   *   On AWS error.
   */
  public function getAllLanguageCodes(?VoiceEngine $engine = NULL): array;

  /**
   * Returns a list language names.
   *
   * @param \Drupal\polly\Voice\VoiceEngine|null $engine
   *   If passed, only languages that are supported by the engine will be
   *   returned.
   *
   * @return array<string, string|\Stringable>
   */
  public function getAllLanguageNames(?VoiceEngine $engine = NULL): array;

  /**
   * Returns a list of country names.
   *
   * @return array<string, string|\Stringable>
   *   The country names keyed by country code.
   */
  public function getAllCountryNames(): array;

}
