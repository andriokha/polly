<?php

declare(strict_types=1);

namespace Drupal\polly;

use Aws\AwsClientInterface;
use Aws\Polly\PollyClient;
use Aws\S3\S3ClientInterface;
use Drupal\aws\AwsClientFactoryInterface;
use Drupal\polly\Exception\NoAwsClientException;

/**
 * Provides helper methods for getting AWS clients for using Polly.
 */
trait AwsClientTrait {

  protected AwsClientFactoryInterface $awsClientFactory;

  /**
   * Sets the AWS client factory.
   */
  protected function setAwsClientFactory(AwsClientFactoryInterface $factory): void {
    $this->awsClientFactory = $factory;
  }

  /**
   * Returns whether the client factory can return a polly client.
   */
  protected function hasPollyClient(): bool {
    return $this->hasAwsClient('polly');
  }

  /**
   * Returns whether the client factory has an S3 client.
   */
  protected function hasS3Client(): bool {
    return $this->hasAwsClient('s3');
  }

  /**
   * Gets the S3 client.
   *
   * @return \Aws\S3\S3ClientInterface
   *
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *   If the client isn't available, eg. no configured AWS profile.
   */
  protected function getS3Client(): S3ClientInterface {
    $s3 = $this->getAwsClient('s3');
    assert($s3 instanceof S3ClientInterface);
    return $s3;
  }

  /**
   * Gets the Polly client.
   *
   * @return \Aws\Polly\PollyClient
   *
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *   If the client isn't available, eg. no configured AWS profile.
   */
  protected function getPollyClient(): PollyClient {
    $polly = $this->getAwsClient('polly');
    assert($polly instanceof PollyClient);
    return $polly;
  }

  /**
   * Returns whether the client factory can return a particular client.
   *
   * @param string $service
   *   The service to check.
   */
  private function hasAwsClient(string $service): bool {
    try {
      return $this->awsClientFactory->getClient($service) !== FALSE;
    }
    catch (\Throwable $e) {
      return FALSE;
    }
  }

  /**
   * Returns whether the client factory has a particular client.
   *
   * @param string $service
   *   The service to check.
   *
   * @throws \Drupal\polly\Exception\NoAwsClientException
   *   If the client isn't available, eg. no configured AWS profile.
   */
  private function getAwsClient(string $service): AwsClientInterface {
    $client = $this->awsClientFactory->getClient($service);
    if (!$client) {
      throw new NoAwsClientException("Couldn't get $service client.");
    }
    assert($client instanceof AwsClientInterface);
    return $client;
  }

}
