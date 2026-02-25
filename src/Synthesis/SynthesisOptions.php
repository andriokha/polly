<?php

declare(strict_types=1);

namespace Drupal\polly\Synthesis;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\polly\Event\OptionsEvent;
use Drupal\polly\Exception\VoiceNotFoundException;
use Drupal\polly\HtmlProcessor;
use Drupal\polly\Lexicon\LexiconManager;
use Drupal\polly\Voice\VoiceEngine;
use Drupal\polly\Voice\VoiceManagerInterface;
use Drupal\ssml\Processor;
use Psr\EventDispatcher\EventDispatcherInterface;
use function iter\func\method;

/**
 * Sets synthesis API call options based on arguments and configuration.
 */
class SynthesisOptions {

  /**
   * Creates the object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory service.
   * @param \Psr\EventDispatcher\EventDispatcherInterface $eventDispatcher
   *   The event dispatcher service.
   * @param \Drupal\polly\HtmlProcessor $htmlProcessor
   *   The HTML processor service.
   * @param \Drupal\polly\Lexicon\LexiconManager $lexiconManager
   *   The lexicon manager.
   * @param \Drupal\ssml\Processor|null $ssml
   *   The SSML service.
   * @param \Drupal\polly\Voice\VoiceManagerInterface $voiceManager
   *   The voice manager.
   */
  public function __construct(
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly EventDispatcherInterface $eventDispatcher,
    protected readonly HtmlProcessor $htmlProcessor,
    protected readonly LexiconManager $lexiconManager,
    protected readonly ?Processor $ssml,
    protected readonly VoiceManagerInterface $voiceManager,
  ) {}

  /**
   * Gets options for a text synthesis request.
   *
   * @param string $text
   *   The text to synthesize.
   * @param string|null $langcode
   *   The preferred language; defaults to the site language.
   * @param string|null $gender
   *   The preferred gender.
   * @param array<mixed> $options
   *   Additional request options.
   * @param array<mixed> $context
   *   Additional context.
   *
   * @return mixed[]
   *   The options array.
   *
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *   If there's no AWS client correctly configured.
   * @throws \Drupal\polly\Exception\VoiceNotFoundException
   *   If no matching voice is available.
   * @throws \ValueError
   *   On an invalid engine name.
   */
  public function options(string $text, ?string $langcode = NULL, ?string $gender = NULL, array $options = [], array $context = []): array {
    $options += $this->getDefaults();
    $voice_id = $options['VoiceId'] ?? NULL;
    $engine = VoiceEngine::from($options['Engine']);
    $language_voices = $this->voiceManager->selectVoiceIds($engine, $gender, $langcode);
    if (!$language_voices) {
      throw new VoiceNotFoundException('No voices for language, engine and gender');
    }
    if ($voice_id && !in_array($voice_id, $language_voices, TRUE)) {
      $voice_id = NULL;
    }
    if (!$voice_id) {
      $voice_id = $this->voiceManager->selectVoiceId($engine, $gender, $langcode, $context);
    }
    $options['VoiceId'] = $voice_id;

    $options['Text'] = $text;

    if (!isset($options['LexiconNames'])) {
      $lexicons = $this->lexiconManager->getActiveLexicons($langcode);
      if ($lexicons) {
        $options['LexiconNames'] = array_map(method('getName'), $lexicons);
      }
    }

    $event = new OptionsEvent($options, $context);
    $this->eventDispatcher->dispatch($event);
    $options = $event->options;

    // Normalize for hashing.
    asort($options);
    if (!empty($options['SpeechMarkTypes'])) {
      sort($options['SpeechMarkTypes']);
    }

    return $options;
  }

  /**
   * Gets options for an HTML synthesis request.
   *
   * @param string $html
   *   The HTML to synthesize.
   * @param string|null $langcode
   *   The preferred language; defaults to the site language.
   * @param string|null $gender
   *   The preferred gender.
   * @param array<mixed> $options
   *   Additional request options.
   * @param array<mixed> $context
   *   Additional context.
   *
   * @return mixed[]
   *   The options array.
   *
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *   If there's no AWS client correctly configured.
   * @throws \Drupal\polly\Exception\VoiceNotFoundException
   *   If no matching voice is available.
   * @throws \ValueError
   *   On an invalid engine name.
   */
  public function htmlOptions(string $html, string $langcode = NULL, ?string $gender, array $options, array $context = []): array {
    $text_type = $options['TextType'] ?? NULL;
    if ($text_type === 'ssml' && !$this->ssml) {
      $text_type = 'text';
    }
    elseif (!$text_type) {
      $text_type = $this->ssml ? 'ssml' : 'text';
    }
    $options['TextType'] = $text_type;
    switch ($text_type) {
      case 'text':
        $text = $this->htmlProcessor->htmlToText($html);
        break;

      case 'ssml':
        assert($this->ssml !== NULL);
        try {
          $text = $this->ssml->htmlToSsml($html, 'utf-8', $options);
        }
        catch (\Exception $e) {
          $text = $this->htmlProcessor->htmlToText($html);
        }
        break;
    }
    return $this->options($text, $langcode, $gender, $options, $context);
  }

  /**
   * Returns a hash of the given options.
   *
   * @param array $options
   *
   * @return string
   */
  public function hash(array $options): string {
    return hash('sha256', json_encode($options));
  }

  /**
   * Gets default options from config.
   *
   * @return array<string, string>
   *   The default options.
   */
  protected function getDefaults(): array {
    /** @var array{engine: string, output_format: string} $defaults */
    $defaults = $this->getConfig()->get('defaults');
    $map = [
      'Engine' => 'engine',
      'OutputFormat' => 'output_format',
    ];
    return array_map(fn (string $key): string => $defaults[$key], $map);
  }

  /**
   * Returns the polly config.
   */
  protected function getConfig(): ImmutableConfig {
    return $this->configFactory->get('polly.settings');
  }

}
