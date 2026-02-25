<?php

declare(strict_types=1);

namespace Drupal\Tests\polly\Kernel;

use Aws\Polly\PollyClient;
use Aws\S3\S3Client;
use Drupal\aws\AwsClientFactoryInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\KernelTests\Core\Entity\EntityKernelTestBase;
use Prophecy\Argument;
use Prophecy\Prophecy\ObjectProphecy;
use Psr\Log\LoggerInterface;

/**
 * Provides a kernel test base for Polly tests.
 */
class PollyKernelTestBase extends EntityKernelTestBase {

  /**
   * The modules to enable.
   *
   * @var array
   */
  protected static $modules = [
    'system',
    'file',
    'link',
    'aws',
    'polly',
  ];

  /**
   * The AWS client factory prophecy.
   *
   * @var \Prophecy\Prophecy\ObjectProphecy<\Drupal\aws\AwsClientFactoryInterface>
   */
  protected ObjectProphecy $clientFactory;

  /**
   * The S3 client prophecy.
   *
   * @var \Prophecy\Prophecy\ObjectProphecy<\Aws\S3\S3Client>
   */
  protected ObjectProphecy $s3Client;

  /**
   * The Polly client prophecy.
   *
   * @var \Prophecy\Prophecy\ObjectProphecy<\Aws\Polly\PollyClient>
   */
  protected ObjectProphecy $pollyClient;

  /**
   * The logger factory prophecy.
   *
   * @var \Prophecy\Prophecy\ObjectProphecy<\Drupal\Core\Logger\LoggerChannelFactoryInterface>
   */
  protected ObjectProphecy $loggerFactory;

  /**
   * An array of logger prophecies keyed by channel name.
   *
   * @var array<string, \Prophecy\Prophecy\ObjectProphecy<LoggerInterface>>
   */
  protected array $loggers;

  /**
   * Whether to override the AWS client factory service with a mock.
   *
   * @var bool
   */
  protected static bool $mockClientFactory = TRUE;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig('polly');

    $this->s3Client = $this->prophesize(S3Client::class);
    $this->pollyClient = $this->prophesize(PollyClient::class);
    $this->clientFactory = $this->prophesize( AwsClientFactoryInterface::class);
    $this->clientFactory->getClient('s3')->willReturn($this->s3Client->reveal());
    $this->clientFactory->getClient('polly')->willReturn($this->pollyClient->reveal());
    if (static::$mockClientFactory) {
      $this->container->set('aws.client_factory', $this->clientFactory->reveal());
    }

    $this->loggerFactory = $this->prophesizeService('logger.factory', LoggerChannelFactoryInterface::class);
    $this->loggers['polly'] = $this->prophesizeLogger('polly');
    // Provide a stub for other loggers.
    $this->loggerFactory->get(Argument::any())->
      willReturn($this->prophesize(LoggerInterface::class)->reveal());
  }

  /**
   * Creates a prophecy and adds it to the service container.
   *
   * @template T of object
   *
   * @param string $service_name
   *   The service name.
   * @param class-string<T> $class_or_interface
   *   The class to mock.
   *
   * @return \Prophecy\Prophecy\ObjectProphecy<T>
   */
  protected function prophesizeService(string $service_name, string $class_or_interface): Object {
    $prophecy = $this->prophesize($class_or_interface);
    $this->container->set($service_name, $prophecy->reveal());
    return $prophecy;
  }

  /**
   *
   *
   * @param string $channel
   *
   * @return \Prophecy\Prophecy\ObjectProphecy<LoggerInterface>
   */
  protected function prophesizeLogger(string $channel): ObjectProphecy {
    $logger = $this->prophesize(LoggerInterface::class);
    $this->loggerFactory->get($channel)->willReturn($logger->reveal());
    return $logger;
  }

}
