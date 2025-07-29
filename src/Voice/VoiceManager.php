<?php

declare(strict_types=1);

namespace Drupal\polly\Voice;

use Drupal\aws\AwsClientFactoryInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\KeyValueStore\KeyValueExpirableFactoryInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Locale\CountryManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\polly\AwsClientTrait;
use Drupal\polly\Event\GetVoiceEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use function iter\flatten;
use function iter\func\index;
use function iter\func\method;
use function iter\map;
use function iter\reindex;
use function iter\toArray;
use function iter\toArrayWithKeys;

/**
 * Supports querying voices based on different criteria.
 *
 * In comments, 'long langcode' refers to language codes containing a country,
 * as typically (but not always) passed to Polly synthesis calls. They consist
 * of ISO language and country identifiers. For example 'en-US' or 'pt-BR'.
 *
 * @todo I should create one or more classes to represent languages, my
 *   terminology is a bit unclear and direct manipulation of language codes
 *   abounds.
 * @todo Enum gender.
 */
class VoiceManager {

  use AwsClientTrait;
  use StringTranslationTrait;

  /**
   * A cache of voices.
   *
   * @var array<string, \Drupal\polly\Voice\Voice>
   */
  protected array $voices = [];

  /**
   * Creates the manager.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Locale\CountryManagerInterface $countryManager
   *   The country manager.
   * @param \Psr\EventDispatcher\EventDispatcherInterface $eventDispatcher
   *   The event dispatcher.
   * @param \Drupal\Core\KeyValueStore\KeyValueExpirableFactoryInterface $expirableFactory
   *   The key value factory.
   * @param \Drupal\Core\Language\LanguageManagerInterface $languageManager
   *   The language manager.
   * @param \Drupal\aws\AwsClientFactoryInterface $client_factory
   *   The AWS client factory.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $string_translation
   */
  public function __construct(
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly CountryManagerInterface $countryManager,
    protected readonly EventDispatcherInterface $eventDispatcher,
    protected readonly KeyValueExpirableFactoryInterface $expirableFactory,
    protected readonly LanguageManagerInterface $languageManager,
    AwsClientFactoryInterface $client_factory,
    TranslationInterface $string_translation,
  ) {
    $this->setAwsClientFactory($client_factory);
    $this->setStringTranslation($string_translation);
  }

  /**
   * Gets a voice by its ID.
   *
   * @param string $id
   *   The voice ID.
   *
   * @return \Drupal\polly\Voice\Voice
   *   The voice
   *
   * @throws \RuntimeException
   *   If the voice doesn't exist.
   */
  public function getVoice(string $id): Voice {
    return $this->getVoices()[$id] ?? throw new \RuntimeException("Voice '$id' doesn't exist.");
  }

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
   */
  public function selectVoiceId(VoiceEngine $engine, ?string $gender = NULL, ?string $langcode = NULL, array $context = []): string {
    return $this->selectVoice($engine, $gender, $langcode, $context)->getId();
  }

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
   */
  public function selectVoice(VoiceEngine $engine, ?string $gender = null, ?string $langcode = NULL, array $context = []): Voice {
    $event = new GetVoiceEvent($engine, $gender, $langcode, $context);
    $this->eventDispatcher->dispatch($event);
    if ($event->voiceId) {
      return $this->getVoice($event->voiceId);
    }
    $engine = $event->engine;
    $gender = $event->gender;
    $langcode = $event->langcode;

    if (!$langcode) {
      $langcode = $this->languageManager->getCurrentLanguage()->getId();
    }

    $voices = $this->selectVoices($engine, $gender, $langcode);
    if (!count($voices)) {
      throw new \RuntimeException("Couldn't find a $gender voice for the '{$engine->value}' engine using langcode $langcode.");
    }

    // If $langcode is short, get the preferred long langcode.
    $long_langcode = $this->getPreferredLongLangcode($engine, $langcode);
    if ($long_langcode) {
      $langcode = $long_langcode;
    }

    // Try to use the config to find the preferred voice for a long langcode.
    $preferred_voice = $this->getConfig()->get("preferred_voices.{$engine->value}.$langcode");
    if ($preferred_voice && isset($voices[$preferred_voice])) {
      return $voices[$preferred_voice];
    }

    return reset($voices);
  }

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
   */
  public function selectVoices(VoiceEngine $engine, ?string $gender = NULL, ?string $langcode = NULL): array {
    if (!$langcode) {
      $langcode = $this->languageManager->getCurrentLanguage()->getId();
    }
    $voice_matches = fn(Voice $voice): bool
      => $voice->supportsLanguage($langcode)
      && $voice->supportsEngine($engine)
      && (!$gender || $voice->getGender() === strtolower($gender));

    $allVoices = $this->getVoices();
    return array_filter($allVoices, $voice_matches);
  }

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
   */
  public function selectVoiceIds(VoiceEngine $engine, ?string $gender = NULL, ?string $langcode = NULL): array {
    // @phpstan-ignore return.type
    return array_values(array_map(method('getId'), $this->selectVoices($engine, $gender, $langcode)));
  }

  /**
   * Gets all voices, optionally filtered by engine.
   *
   * @param ?\Drupal\polly\Voice\VoiceEngine $engine
   *   The engine to filter by.
   *
   * @return array<string, \Drupal\polly\Voice\Voice>
   *
   * @throws \Aws\Exception\AwsException
   *   On error
   *
   * @todo Make the voice cache lifetime configurable.
   * @todo Make it possible to load only the desired voices.
   */
  public function getVoices(?VoiceEngine $engine = NULL): array {
    if (!$this->voices) {
      $cache = $this->expirableFactory->get('polly.voice_manager');
      $voices = $cache->get('voices');
      if ($voices === NULL) {
        $polly = $this->getPollyClient();
        $voices = $polly->describeVoices()->get('Voices');
        assert(is_array($voices));
        $voices = toArrayWithKeys(reindex(index('Id'), $voices));
        $cache->setWithExpire('voices', $voices, 6 * 60 * 60);
      }
      assert(is_array($voices));
      $this->voices = array_map(fn(array $voice): Voice => new Voice($voice), $voices);
    }

    if (!$engine) {
      return $this->voices;
    }

    // @phpstan-ignore argument.type
    return array_filter($this->voices, method('supportsEngine', [$engine]));
  }

  /**
   * Returns a list of all languages supported by Polly.
   *
   * @param \Drupal\polly\Voice\VoiceEngine|null $engine
   *   An optional engine to filter the results by.
   *
   * @return list<string>
   *   An indexed array of languages.
   */
  public function getAllLanguages(?VoiceEngine $engine = NULL): array {
    $languages = map(method('getAllLanguageCodes'), $this->getVoices($engine));
    $languages = flatten($languages);
    $languages = map(fn (string $language_code): string => explode('-', $language_code, 2)[0], $languages);
    $languages = array_unique(toArray($languages));
    sort($languages);
    return $languages;
  }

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
   */
  public function getPreferredLongLangcode(VoiceEngine $engine, string $short_langcode): ?string {
    $preferred_countries = $this->getConfig()->get("preferred_countries.$short_langcode");
    if (!$preferred_countries) {
      return NULL;
    }
    $voices = $this->getVoices($engine);
    $by_long_langcode = [];
    foreach ($voices as $voice) {
      assert($voice instanceof Voice);
      foreach ($voice->getAllLanguageCodes() as $long_langcode) {
        $by_long_langcode[$long_langcode][] = $voice;
      }
    }
    foreach ($preferred_countries as $long_langcode) {
      if (isset($by_long_langcode[$long_langcode])) {
        return $long_langcode;
      }
    }
    return NULL;
  }

  /**
   * Returns a list of all (usally long) language codes supported by Polly.
   *
   * @param \Drupal\polly\Voice\VoiceEngine|null $engine
   *   An optional engine to filter the results by.
   *
   * @return list<string>
   *   An indexed array of language codes.
   */
  public function getAllLanguageCodes(?VoiceEngine $engine = NULL): array {
    $languages = map(method('getAllLanguageCodes'), $this->getVoices($engine));
    $languages = flatten($languages);
    $languages = array_unique(toArray($languages));
    sort($languages);
    return $languages;
  }

  /**
   * Returns a list language names.
   *
   * @param \Drupal\polly\Voice\VoiceEngine|null $engine
   *   If passed, only languages that are supported by the engine will be
   *   returned.
   *
   * @return array<string, string|\Stringable>
   */
  public function getAllLanguageNames(?VoiceEngine $engine = NULL): array {
    $language_names = array_map(index(0), $this->languageManager->getStandardLanguageList());
    $overrides = ['pt' => $this->t("Portuguese")];
    $additions = ['arb' => $this->t("Arabic (Standard)")];
    $language_names = $overrides + $language_names + $additions;
    asort($language_names);

    return array_intersect_key($language_names, array_flip($this->getAllLanguages($engine)));
  }

  /**
   * Returns a list of country names.
   *
   * @return array<string, string|\Stringable>
   *   The country names keyed by country code.
   */
  public function getAllCountryNames(): array {
    return $this->countryManager->getList() + [
      'GB-WLS' => $this->t("Wales"),
    ];
  }

  /**
   * Returns the polly config.
   */
  protected function getConfig(): ImmutableConfig {
    return $this->configFactory->get('polly.settings');
  }

}
