<?php

declare(strict_types=1);

namespace Drupal\polly\SynthesisTask;

use Drupal\Core\Entity\EntityInterface;
use Drupal\polly\EntityRenderer;

/**
 * Provides methods for synthesizing speech tasks.
 *
 * @todo Enum text type.
 */
class TaskSynthesizer {

  public function __construct(
    protected readonly EntityRenderer $entityRenderer,
    protected readonly SynthesisTaskOptions $options,
    protected readonly SynthesisTaskManager $taskManager,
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
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *   If there's no AWS client correctly configured.
   * @throws \Drupal\polly\Exception\VoiceNotFoundException
   *   If no matching voice is available.
   * @throws \ValueError
   *   On an invalid engine name.
   */
  public function textToSpeech(string $text, ?string $langcode = NULL, ?string $gender = NULL, array $options = [], array $context = []): array {
    $options = $this->options->options($text, $langcode, $gender, $options);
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
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *   If there's no AWS client correctly configured.
   * @throws \Drupal\polly\Exception\VoiceNotFoundException
   *   If no matching voice is available.
   * @throws \ValueError
   *   On an invalid engine name.
   */
  public function htmlToSpeech(string $html, ?string $langcode = NULL, ?string $gender = NULL, array $options = [], array $context = []): array {
    $options = $this->options->htmlOptions($html, $langcode, $gender, $options, $context);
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

}
