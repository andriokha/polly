<?php

declare(strict_types=1);

namespace Drupal\polly\Voice;

use Drupal\polly\Utility\EnumValuesTrait;

enum VoiceEngine: string {

  use EnumValuesTrait;

  case Standard = 'standard';

  case Neural = 'neural';

  case Generative = 'generative';

  case LongForm = 'long-form';

}
