<?php

declare(strict_types=1);

namespace Drupal\polly_synthesis_task\Entity;

class ViewsData {

  /**
   * Implements hook_views_data_alter().
   */
  function viewsDataAlter(array &$data): void {
    // Use the list_field filter for the status field so there's a select list
    // of allowed values.
    $data['polly_synthesis_task']['status']['filter']['id'] = 'list_field';
    $data['polly_synthesis_task']['status']['filter']['field_name'] = 'status';
  }

}
