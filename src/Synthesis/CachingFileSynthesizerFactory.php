<?php

declare(strict_types=1);

namespace Drupal\polly\Synthesis;

use Drupal\Core\File\FileSystemInterface;
use Drupal\file\FileRepositoryInterface;

/**
 * Creates caching file synthesizers.
 *
 * @see \Drupal\polly\Synthesis\CachingFileSynthesizer
 */
class CachingFileSynthesizerFactory {

  /**
   * Creates the factory.
   *
   * @param \Drupal\file\FileRepositoryInterface $fileRepository
   *   The file repository.
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   The file system service.
   * @param \Drupal\polly\Synthesis\Synthesizer $synthesizer
   *   The synthesizer.
   * @param \Drupal\polly\Synthesis\SynthesisOptions $options
   *   The synthesizer options helper.
   */
  public function __construct(
    protected readonly FileRepositoryInterface $fileRepository,
    protected readonly FileSystemInterface $fileSystem,
    protected readonly Synthesizer $synthesizer,
    protected readonly SynthesisOptions $options,
  ) {}

  /**
   * Creates a caching file synthesizer.
   *
   * @param string $directory
   *   The directory to store the file in.
   * @param string $filePrefix
   *   The prefix to save the file with.
   * @param string $fileSuffix
   *   The suffix to save the file with (before the extension).
   *
   * @return \Drupal\polly\Synthesis\CachingFileSynthesizer
   */
  public function get(string $directory, string $filePrefix = 'polly-', string $fileSuffix = ''): CachingFileSynthesizer {
    return new CachingFileSynthesizer(
      $this->fileRepository,
      $this->fileSystem,
      $this->synthesizer,
      $this->options,
      $directory,
      $filePrefix,
      $fileSuffix,
    );
  }

}
