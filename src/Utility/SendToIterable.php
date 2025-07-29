<?php

declare(strict_types=1);

namespace Drupal\polly\Utility;

/**
 * Converts a stream of method calls into an iterable source.
 *
 * @todo Move out to somewhere general.
 * @todo Support phpstan generics.
 */
class SendToIterable {

  /**
   * The fiber running the callback.
   */
  protected readonly \Fiber $fiber;

  /**
   * The unique object that signals the end of the stream.
   *
   * @var \stdClass
   */
  protected static \stdClass $end;

  /**
   * Creates the object.
   *
   * @param callable(iterable): mixed $callback
   *   A callable that accepts an iterable source, to be populated by calls to
   *   ::send().
   */
  public function __construct(callable $callback) {
    $this->fiber = new \Fiber(fn () => $callback($this->toIterable()));
  }

  /**
   * Destructs the object.
   */
  public function __destruct() {
    if ($this->fiber->isStarted() && !$this->fiber->isTerminated()) {
      trigger_error(__CLASS__ . "::complete() wasn't called before the object was destructed.", E_USER_WARNING);
    }
  }

  /**
   * Sends a value to the iterable.
   *
   * @param mixed $value
   *   The value
   */
  public function send(mixed $value): void {
    if (!$this->fiber->isStarted()) {
      $this->fiber->start();
    }
    $this->fiber->resume($value);
  }

  /**
   * Signals the end of the stream.
   *
   * @return mixed
   *   The return value from the callback passed to the constructor.
   */
  public function complete(): mixed {
    $this->send($this->end());
    assert($this->fiber->isTerminated());
    return $this->fiber->getReturn();
  }

  /**
   * The method that provides an iterable of the values.
   */
  protected function toIterable(): iterable {
    while (($value = \Fiber::suspend()) !== $this->end()) {
      yield $value;
    }
  }

  /**
   * Returns the unique end object.
   */
  protected function end(): \stdClass {
    if (!isset(static::$end)) {
      static::$end = new \stdClass();
    }
    return static::$end;
  }

}
