<?php

declare(strict_types=1);

namespace Drupal\polly\SynthesisTask;

use Aws\Exception\AwsException;
use Drupal\aws\AwsClientFactoryInterface;
use Drupal\polly\AwsClientTrait;
use Drupal\polly\Exception\AggregateException;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Supports working with synthesis tasks via the API.
 *
 * @todo I don't think I should be deleting objects by parsing their URLs, it
 *   feels brittle. Store region, bucket and key explicitly on the entity.
 */
class SynthesisTaskManager {

  use AwsClientTrait;

  /**
   * Creates the manager.
   *
   * @param \Drupal\aws\AwsClientFactoryInterface $client_factory
   *   The AWS client factory.
   */
  public function __construct(
    protected readonly EventDispatcherInterface $eventDispatcher,
    AwsClientFactoryInterface $client_factory,
  ) {
    $this->setAwsClientFactory($client_factory);
  }

  /**
   * Creates a synthesis task via the API.
   *
   * @param array $options
   *   The options to use.
   *
   * @return array
   *   The speech synthesis task array.
   *
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *   If the Polly client can't be retrieved.
   * @throws \Aws\Exception\AwsException
   *   On API error.
   */
  public function create(array $options): array {
    $polly = $this->getPollyClient();
    $result = $polly->startSpeechSynthesisTask($options);
    return $result->get('SynthesisTask');
  }

  /**
   * Deletes S3 objects associated with specific URLs.
   *
   * @param list<string> $urls
   *   An array of URLs.
   *
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *   On failure to get the S3 client.
   * @throws \Drupal\polly\Exception\AggregateException<\InvalidArgumentException|\Aws\Exception\AwsException>
   *   On exceptions parsing the URLs or deleting the objects.
   */
  public function deleteByUrls(array $urls): void {
    $s3 = $this->getS3Client();

    $keys = [];
    $exceptions = [];

    foreach ($urls as $url) {
      try {
        [$bucket, $key] = $this->parseS3Url($url);
        $keys[$bucket][] = $key;
      }
      catch (\InvalidArgumentException $e) {
        $exceptions[] = $e;
      }
    }
    foreach ($keys as $bucket => $bucket_keys) {
      // There's a maximum of 1000 keys allowed in a single call.
      // @see https://docs.aws.amazon.com/AmazonS3/latest/API/API_DeleteObjects.html
      foreach (array_chunk($bucket_keys, 1000) as $chunk_keys) {
        try {
          $s3->deleteObjects([
            'Bucket' => $bucket,
            'Delete' => [
              'Objects' => array_map(fn(string $key): array => [
                'Key' => $key
              ], $chunk_keys),
            ],
          ]);
        }
        catch (AwsException $e) {
          $exceptions[] = $e;
        }
      }
    }
    if ($exceptions) {
      throw new AggregateException($exceptions);
    }
  }

  /**
   * Parses an S3 URL into bucket and path.
   *
   * @param string $url
   *   The URL to parse.
   *
   * @return array{string, string}
   *   An indexed array containing:
   *   - the bucket name;
   *   - the object key.
   *
   * @throws \InvalidArgumentException
   *   If the URL can't be parsed.
   */
  protected function parseS3Url(string $url): array {
    $pieces = parse_url($url);
    if ($pieces === FALSE) {
      throw new \InvalidArgumentException("'$url' is not a valid URL.");
    }
    $required = ['scheme', 'host', 'path'];
    if (array_diff_key(array_flip($required), $pieces)) {
      throw new \InvalidArgumentException("'$url' is not a valid external URL.");
    }
    if (!str_starts_with($pieces['host'], 's3.') || !str_ends_with($pieces['host'], '.amazonaws.com')) {
      throw new \InvalidArgumentException("'$url' is not a valid S3 object URL.");
    }
    $path_pieces = explode('/', substr($pieces['path'], 1), 2);
    if (count($path_pieces) < 2) {
      throw new \InvalidArgumentException("'$url' is not a valid S3 object URL.");
    }
    return $path_pieces;
  }

}
