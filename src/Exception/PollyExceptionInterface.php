<?php

declare(strict_types=1);

namespace Drupal\polly\Exception;

/**
 * This provides a common interface for all exceptions provided by this module.
 *
 * Note that the module doesn't wrap and rethrow exceptions from the AWS module,
 * so frequently you will need to also catch them.
 */
interface PollyExceptionInterface extends \Throwable {

}
