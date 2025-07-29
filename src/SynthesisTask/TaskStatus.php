<?php

declare(strict_types=1);

namespace Drupal\polly\SynthesisTask;

enum TaskStatus: string {

  case Scheduled = 'scheduled';

  case InProgress = 'inProgress';

  case Completed = 'completed';

  case Failed = 'failed';

}
