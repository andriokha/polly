<?php

declare(strict_types=1);

namespace Drupal\polly\Utility;

use Drupal\Core\Utility\Error as CoreError;
use Drupal\polly\Exception\AggregateException;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

class Error {

  /**
   * Log formatted exception messages to the provided logger.
   *
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger.
   * @param \Drupal\polly\Exception\AggregateException $exception
   *   The exception.
   * @param string $message
   *   (optional) The message.
   * @param array $additional_variables
   *   (optional) Any additional variables.
   * @param string $level
   *   The PSR log level. Must be valid constant in \Psr\Log\LogLevel.
   */
  public static function logExceptions(LoggerInterface $logger, AggregateException $exception, string $message = CoreError::DEFAULT_ERROR_MESSAGE, array $additional_variables = [], string $level = LogLevel::ERROR): void {
    $exception->handle(fn (\Exception $e) => $logger->log($level, $message, CoreError::decodeException($exception) + $additional_variables));
  }


}
