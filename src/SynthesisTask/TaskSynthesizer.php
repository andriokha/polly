<?php

declare(strict_types=1);

namespace Drupal\polly\SynthesisTask;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Entity\EntityInterface;
use Drupal\polly\EntityRenderer;
use Drupal\polly\Event\OptionsEvent;
use Drupal\polly\HtmlProcessor;
use Drupal\polly\Lexicon\LexiconManager;
use Drupal\polly\Voice\VoiceEngine;
use Drupal\polly\Voice\VoiceManagerInterface;
use Drupal\ssml\Processor;
use Psr\EventDispatcher\EventDispatcherInterface;
use function \iter\func\method;

/**
 * Provides methods for synthesizing speech tasks.
 *
 * @todo Enum text type.
 */
class TaskSynthesizer {

  public function __construct(
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly EntityRenderer $entityRenderer,
    protected readonly EventDispatcherInterface $eventDispatcher,
    protected readonly HtmlProcessor $htmlProcessor,
    protected readonly LexiconManager $lexiconManager,
    protected readonly ?Processor $ssml,
    protected readonly SynthesisTaskManager $taskManager,
    protected readonly VoiceManagerInterface $voiceManager,
  ) {}

  /**
   * Creates a synthesis task for the text.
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
   *   The synthesis task array.
   *
   * @throws \RuntimeException
   *   If the Polly client can't be retrieved.
   * @throws \Aws\Exception\AwsException
   *   On API error.
   */
  public function textToSpeech(string $text, ?string $langcode = NULL, ?string $gender = NULL, array $options = [], array $context = []): array {
    $options = $this->requestOptions($text, $langcode, $gender, $options);
    return $this->taskManager->create($options);
  }

  /**
   * Creates a synthesis task for the HTML.
   *
   * @param string $html
   *   The HTML to synthesize.
   * @param string|null $langcode
   *   The preferred language; defaults to the site language.
   * @param string|null $gender
   *   The preferred gender.
   * @param array $options
   *   Additional request options.
   * @param array<mixed> $context
   *   Additional context.
   *
   * @return mixed[]
   *   The synthesis task array.
   *
   * @throws \RuntimeException
   *   If the Polly client can't be retrieved.
   * @throws \Aws\Exception\AwsException
   *   On API error.
   */
  public function htmlToSpeech(string $html, ?string $langcode = NULL, ?string $gender = NULL, array $options = [], array $context = []): array {
    $options = $this->htmlRequestOptions($html, $langcode, $gender, $options, $context);
    return $this->taskManager->create($options);
  }

  /**
   * Creates a synthesis task for the entity rendered in a view mode.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity to synthesize.
   * @param string $view_mode
   *   The view mode to render the entity in.
   * @param string|null $langcode
   *   The preferred language; defaults to the site language.
   * @param string|null $gender
   *   The preferred gender.
   * @param array $options
   *   Additional request options.
   * @param array<mixed> $context
   *   Additional context.
   *
   * @return mixed[]
   *   The synthesis task array.
   *
   * @throws \RuntimeException
   *   If the Polly client can't be retrieved.
   * @throws \Aws\Exception\AwsException
   *   On API error.
   */
  public function entityToSpeech(EntityInterface $entity, string $view_mode, ?string $langcode = NULL, ?string $gender = NULL, array $options = [], array $context = []) {
    $html = $this->entityRenderer->render($entity, $view_mode, $langcode);
    $context += [
      'source' => $entity,
      'view_mode' => $view_mode,
    ];
    return $this->htmlToSpeech($html, $langcode, $gender, $options, $context);
  }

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
   * @throws \RuntimeException
   *   If no matching voice is available.
   */
  public function requestOptions(string $text, ?string $langcode = NULL, ?string $gender = NULL, array $options = [], array $context = []): array {
    $options += $this->getSpeechSynthesisDefaults();
    $voice_id = $options['VoiceId'] ?? NULL;
    $engine = VoiceEngine::from($options['Engine']);
    $language_voices = $this->voiceManager->selectVoiceIds($engine, $gender, $langcode);
    if (!$language_voices) {
      throw new \RuntimeException('No voices for language, engine and gender');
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
   * @throws \RuntimeException
   *   If no matching voice is available.
   */
  public function htmlRequestOptions(string $html, string $langcode = NULL, ?string $gender, array $options, array $context = []): array {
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
    return $this->requestOptions($text, $langcode, $gender, $options, $context);
  }

  /**
   * Gets default options from config.
   *
   * @return array<string, string>
   *   The default options.
   */
  protected function getSpeechSynthesisDefaults(): array {
    /** @var array{engine: string, output_format: string, s3_bucket: string, s3_key_prefix: string} $defaults */
    $defaults = $this->getConfig()->get('defaults');
    $map = [
      'Engine' => 'engine',
      'OutputFormat' => 'output_format',
      'OutputS3BucketName' => 's3_bucket',
      'OutputS3KeyPrefix' => 's3_key_prefix',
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
