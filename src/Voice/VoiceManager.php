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
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\polly\AwsClientTrait;
use Drupal\polly\Event\GetVoiceEvent;
use Drupal\polly\Exception\VoiceNotFoundException;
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
 * @todo Use a cache bin like a normal person.
 * @todo I should create one or more classes to represent languages, my
 *   terminology is a bit unclear and direct manipulation of language codes
 *   abounds.
 * @todo Enum gender.
 * @todo Make the voice cache lifetime configurable.
 * @todo Make it possible to load only the desired voices.
 */
class VoiceManager implements VoiceManagerInterface {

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
   * {@inheritdoc}
   */
  public function getVoice(string $id): Voice {
    return $this->getVoices()[$id] ?? throw new VoiceNotFoundException("Voice '$id' doesn't exist.");
  }

  /**
   * {@inheritdoc}
   */
  public function selectVoiceId(VoiceEngine $engine, ?string $gender = NULL, ?string $langcode = NULL, array $context = []): string {
    return $this->selectVoice($engine, $gender, $langcode, $context)->getId();
  }

  /**
   * {@inheritdoc}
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
      throw new VoiceNotFoundException("Couldn't find a $gender voice for the '{$engine->value}' engine using langcode $langcode.");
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
   * {@inheritdoc}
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
   * {@inheritdoc}
   */
  public function selectVoiceIds(VoiceEngine $engine, ?string $gender = NULL, ?string $langcode = NULL): array {
    // @phpstan-ignore return.type
    return array_values(array_map(method('getId'), $this->selectVoices($engine, $gender, $langcode)));
  }

  /**
   * {@inheritdoc}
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
   * {@inheritdoc}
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
   * {@inheritdoc}
   */
  public function getPreferredLongLangcode(VoiceEngine $engine, string $short_langcode): ?string {
    /** @var list<string> $preferred_countries */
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
   * {@inheritdoc}
   */
  public function getAllLanguageCodes(?VoiceEngine $engine = NULL): array {
    $languages = map(method('getAllLanguageCodes'), $this->getVoices($engine));
    $languages = flatten($languages);
    $languages = array_unique(toArray($languages));
    sort($languages);
    return $languages;
  }

  /**
   * {@inheritdoc}
   */
  public function getAllLanguageNames(?VoiceEngine $engine = NULL): array {
    $language_names = array_map(index(0), $this->languageManager->getStandardLanguageList());
    $language_names= array_map(fn (string $label): TranslatableMarkup => new TranslatableMarkup($label), $language_names);
    $overrides = ['pt' => $this->t("Portuguese")];
    $additions = [
      'arb' => $this->t("Arabic (Standard)"),
      'cmn' => $this->t("Mandarin Chinese"),
      'yue' => $this->t("Yue Chinese"),
    ];
    $language_names = $overrides + $language_names + $additions;
    asort($language_names);

    return array_intersect_key($language_names, array_flip($this->getAllLanguages($engine)));
  }

  /**
   * {@inheritdoc}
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
