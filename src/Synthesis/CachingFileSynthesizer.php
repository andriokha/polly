<?php

declare(strict_types=1);

namespace Drupal\polly\Synthesis;

use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\file\FileInterface;
use Drupal\file\FileRepositoryInterface;

/**
 * A simple synthesizing service that returns a file entity.
 *
 * The filename is based on a hash of the request options, and if a file already
 * exists it will be returned rather than making a fresh API call.
 */
class CachingFileSynthesizer {

  /**
   * Creates the synthesizer.
   *
   * @param \Drupal\file\FileRepositoryInterface $fileRepository
   *   The file repository.
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   The file system service.
   * @param \Drupal\polly\Synthesis\Synthesizer $synthesizer
   *   The basic synthesizer service.
   * @param \Drupal\polly\Synthesis\SynthesisOptions $options
   *   The synthesis options helper.
   * @param string $directory
   *   The directory to store the file in.
   * @param string $filePrefix
   *   The prefix to save the file with.
   * @param string $fileSuffix
   *   The suffix to save the file with (before the extension).
   */
  public function __construct(
    protected readonly FileRepositoryInterface $fileRepository,
    protected readonly FileSystemInterface $fileSystem,
    protected readonly Synthesizer $synthesizer,
    protected readonly SynthesisOptions $options,
    protected readonly string $directory,
    protected readonly string $filePrefix,
    protected readonly string $fileSuffix,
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
  public function textToFile(string $text, int $file_status = FileInterface::STATUS_PERMANENT, ?string $langcode = NULL, ?string $gender = NULL, array $options = [], array $context = []): FileInterface {
    $options = $this->options->options($text, $langcode, $gender, $options, $context);
    $hash = $this->options->hash($options);
    $extension = match ($options['OutputFormat']) {
      'ogg_vorbis' => 'ogg',
      default => strtolower($options['OutputFormat']),
    };

    $file = $this->loadFromCache($hash, $extension);
    if ($file) {
      return $file;
    }

    $filename = $this->getFilePath($hash, $extension);
    $directory = dirname($filename);
    if (!$this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY)) {
      throw new \RuntimeException("Couldn't prepare temporary directory '$directory'.");
    }

    $audio = $this->synthesizer->textToSpeech($text, $langcode, $gender, $options, $context);

    // Note while writeData() always writes the file content, it will return an
    // existing file entity if there's one matching the URI, so we can't make
    // any assumptions about the current file status.
    $file = $this->fileRepository->writeData($audio, $filename, FileExists::Replace);
    if ($file_status === FileInterface::STATUS_PERMANENT && $file->isTemporary()) {
      $file->setPermanent();
      $file->save();
    }
    elseif ($file_status !== FileInterface::STATUS_PERMANENT && $file->isPermanent()) {
      $file->setTemporary();
      $file->save();
    }

    return $file;
  }

  /**
   * Try to load a file based on the hash and extension.
   *
   * @param string $hash
   *   The options hash.
   * @param string $extension
   *   The file extension.
   *
   * @return \Drupal\file\FileInterface|null
   *   The file if it exists; NULL otherwise.
   */
  protected function loadFromCache(string $hash, string $extension): ?FileInterface {
    // If the file data was in temporary:// it might no longer exist, while the
    // file entity still does. Don't return an entity that doesn't have data.
    $filename = $this->getFilePath($hash, $extension);
    if (!file_exists($filename)) {
      return NULL;
    }
    return $this->fileRepository->loadByUri($filename);
  }

  /**
   * Returns the file path to use for a hash and extension.
   *
   * @param string $hash
   *   The options hash.
   * @param string $extension
   *   The file extension.
   */
  protected function getFilePath(string $hash, string $extension): string {
    return "$this->directory/$this->filePrefix{$hash}$this->fileSuffix.$extension";
  }

}
