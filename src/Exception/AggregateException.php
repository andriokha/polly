<?php

declare(strict_types=1);

namespace Drupal\polly\Exception;

/**
 * Provides an exception to contain multiple exceptions.
 *
 * This can be used when a method performs an action on multiple items, and some
 * may fail while others succeed.
 *
 * @template T of \Exception
 */
class AggregateException extends \Exception implements PollyExceptionInterface {

  /**
   * The contained exceptions.
   *
   * @var list<T>
   */
  protected array $innerExceptions;

  /**
   * Creates the exception.
   *
   * @param list<T> $exceptions
   *   The contained eceptions.
   */
  public function __construct(array $exceptions) {
    $count = count($exceptions);
    parent::__construct("$count exceptions occurred.");
    $this->innerExceptions = $exceptions;
  }

  /**
   * Executes the handler for each contained exception.
   *
   * @param callable(T): void $handler
   *   The exception handler.
   */
  public function handle(callable $handler): void {
    array_map($handler, $this->innerExceptions);
  }

}
