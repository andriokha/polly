<?php

declare(strict_types=1);

namespace Drupal\polly\Synthesis;

use Drupal\aws\AwsClientFactoryInterface;
use Drupal\polly\AwsClientTrait;

/**
 * Synthesizes short text or HTML.
 *
 * This uses the SynthesizeSpeech API call that accepts a maximum 3000 billed
 * characters and 6000 total (excluding SSML tags).
 *
 * @see https://docs.aws.amazon.com/polly/latest/dg/API_SynthesizeSpeech.html
 */
class Synthesizer {

  use AwsClientTrait;

  /**
   * Creates the synthesizer.
   *
   * @param \Drupal\polly\Synthesis\SynthesisOptions $options
   *   The options helper object.
   * @param \Drupal\aws\AwsClientFactoryInterface $client_factory
   *   The AWS client factory.
   */
  public function __construct(
    protected readonly SynthesisOptions $options,
    AwsClientFactoryInterface $client_factory,
  ) {
    $this->setAwsClientFactory($client_factory);
  }

  /**
   * Synthesizes the text.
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
   * @return string
   *   The audio data.
   *
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *   If there's no AWS client correctly configured.
   * @throws \Drupal\polly\Exception\VoiceNotFoundException
   *   If no matching voice is available.
   * @throws \ValueError
   *   On an invalid engine name.

   */
  public function textToSpeech(string $text, ?string $langcode = NULL, ?string $gender = NULL, array $options = [], array $context = []): string {
    $options = $this->options->options($text, $langcode, $gender, $options, $context);
    $polly = $this->getPollyClient();
    $result = $polly->synthesizeSpeech($options);
    return $result->get('AudioStream')->getContents();
  }

  /**
   * Synthesizes the HTML.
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
   * @return string
   *   The audio data.
   *
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *   If there's no AWS client correctly configured.
   * @throws \Drupal\polly\Exception\VoiceNotFoundException
   *   If no matching voice is available.
   * @throws \ValueError
   *   On an invalid engine name.
   */
  public function htmlToSpeech(string $html, ?string $langcode = NULL, ?string $gender = NULL, array $options = [], array $context = []): string {
    $options = $this->options->htmlOptions($html, $langcode, $gender, $options, $context);
    $polly = $this->getPollyClient();
    $result = $polly->synthesizeSpeech($options);
    return $result->get('AudioStream')->getContents();
  }

}
