<?php

declare(strict_types=1);

namespace Drupal\polly\Utility;

use function iter\func\property;

trait EnumValuesTrait {

  public static function values(): array {
    return array_map(property('value'), static::cases());
  }

}
