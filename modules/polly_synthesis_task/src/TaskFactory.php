<?php

declare(strict_types=1);

namespace Drupal\polly_synthesis_task;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\polly\EntityRenderer;
use Drupal\polly\SynthesisTask\SynthesisTaskManager;
use Drupal\polly\SynthesisTask\SynthesisTaskOptions;
use Drupal\polly_synthesis_task\Entity\Handler\SynthesisTaskStorageInterface;
use Drupal\polly_synthesis_task\Entity\SynthesisTask;
use Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface;

class TaskFactory {

  /**
   * Creates the factory.
   *
   * @param \Drupal\polly\EntityRenderer $entityRenderer
   *   The entity renderer.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\polly\Synthesis\SynthesisOptions $options
   *   The options helper.
   * @param \Drupal\polly\SynthesisTask\SynthesisTaskManager $taskManager
   *   The task manager.
   */
  public function __construct(
    protected readonly EntityRenderer $entityRenderer,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly SynthesisTaskOptions $options,
    protected readonly SynthesisTaskManager $taskManager,
  ) {}

  /**
   * Returns a task synthesizing the text.
   *
   * @param string $text
   *   The text to synthesize.
   * @param string|null $langcode
   *   The short or long langcode; defaults to the current site language.
   * @param string|null $gender
   *   The gender preference, if any: 'Male' or 'Female'.
   * @param array<mixed> $options
   *   Additional request options.
   * @param array<mixed> $context
   *   The context array.
   *
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *   If there's no AWS client correctly configured.
   * @throws \Drupal\polly\Exception\VoiceNotFoundException
   *   If no matching voice is available.
   * @throws \ValueError
   *   On an invalid engine name.
   */
  public function textToTask(string $text, ?string $langcode = NULL, ?string $gender = NULL, array $options = [], array $context = []): SynthesisTaskInterface {
    $options = $this->options->options($text, $langcode, $gender, $options, $context);
    return $this->create($options);
  }

  /**
   * Returns a task synthesizing the markup.
   *
   * @param string $html
   *   The HTML to synthesize.
   * @param string|null $langcode
   *   The short or long langcode; defaults to the current site language.
   * @param string|null $gender
   *   The gender preference, if any: 'Male' or 'Female'.
   * @param array<mixed> $options
   *   Additional request options.
   * @param array<mixed> $context
   *   The context array.
   *
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *   If there's no AWS client correctly configured.
   * @throws \Drupal\polly\Exception\VoiceNotFoundException
   *   If no matching voice is available.
   * @throws \ValueError
   *   On an invalid engine name.
   */
  public function htmlToTask(string $html, ?string $langcode = NULL, ?string $gender = NULL, array $options = [], array $context = []): SynthesisTaskInterface {
    $options = $this->options->htmlOptions($html, $langcode, $gender, $options, $context);
    return $this->create($options);
  }

  /**
   * Returns a task synthesizing the entity.
   *
   * @param EntityInterface $entity
   *   The HTML to synthesize.
   * @param string $view_mode
   *   The view mode.
   * @param string|null $langcode
   *   The short or long langcode; defaults to the current site language.
   * @param string|null $gender
   *   The gender preference, if any: 'Male' or 'Female'.
   * @param array<mixed> $options
   *   Additional request options.
   * @param array<mixed> $context
   *   The context array.
   *
   * @throws \RuntimeException
   *   If the client can't be found
   * @throws \Aws\Exception\AwsException
   *   On API error.
   */
  public function entityToTask(EntityInterface $entity, string $view_mode, ?string $langcode = NULL, ?string $gender = NULL, array $options = [], $context = []): SynthesisTaskInterface {
    $html = $this->entityRenderer->render($entity, $view_mode, $langcode);
    $context += [
      'source' => $entity,
      'view_mode' => $view_mode,
    ];

    if (!$langcode) {
      $langcode = $entity->language()->getId();
    }
    return $this->htmlToTask($html, $langcode, $gender, $options, $context);
  }

  /**
   * Returns either a new or existing task based on the request options.
   *
   * @param array $options
   *   The API request options.
   *
   * @return SynthesisTaskInterface
   *   The saved synthesis task entity.
   *
   * @throws \RuntimeException
   *   If the client can't be found
   * @throws \Aws\Exception\AwsException
   *   On API error.
   */
  protected function create(array $options): SynthesisTaskInterface {
    $hashes['content'] = $this->contentHash($options);
    $hashes['request'] = $this->requestHash($options);
    $storage = $this->entityTypeManager->getStorage('polly_synthesis_task');
    assert($storage instanceof SynthesisTaskStorageInterface);
    $task = $storage->loadByRequestHash($hashes['request']);
    if ($task) {
      return $task;
    }

    $payload = $this->taskManager->create($options);
    $task = SynthesisTask::createFromPayload($payload, $hashes);
    $task->save();
    return $task;
  }

  /**
   * Returns the content hash for a request.
   *
   * This uniquely identifies the content, but not other attributes like the
   * voice.
   *
   * @param array $options
   *   The request options.
   */
  protected function contentHash(array $options): string {
    $to_hash = array_intersect_key($options, array_flip(['Text', 'TextType']));
    asort($to_hash);
    return $this->hash(json_encode($to_hash));
  }

  /**
   * Returns the request hash for a request.
   *
   * This uniquely identifies the request.
   *
   * @param array $options
   *   The request options.
   */
  protected function requestHash(array $payload): string {
    return $this->hash(json_encode($payload));
  }

  /**
   * Returns a 64 character string of the hash of the value.
   *
   * @param string $value
   *   The value to hash.
   */
  protected function hash(string $value): string {
    return hash('sha256', $value);
  }

}
