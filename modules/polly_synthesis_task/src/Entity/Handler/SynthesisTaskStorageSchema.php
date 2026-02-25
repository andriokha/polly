<?php

declare(strict_types=1);

namespace Drupal\polly_synthesis_task\Entity\Handler;

use Drupal\Core\Entity\Sql\SqlContentEntityStorageSchema;
use Drupal\Core\Field\FieldStorageDefinitionInterface;

/**
 * Provides the Synthesis Task storage schema.
 */
class SynthesisTaskStorageSchema extends SqlContentEntityStorageSchema {

  /**
   * {@inheritdoc}
   *
   * @return array{fields: array<string, mixed>, indexes: array<string, mixed>, "unique keys": array<string, mixed>, "foreign keys": array<string, mixed>}
   */
  protected function getSharedTableFieldSchema(FieldStorageDefinitionInterface $storage_definition, $table_name, array $column_mapping): array {
    $schema = parent::getSharedTableFieldSchema($storage_definition, $table_name, $column_mapping);
    $field_name = $storage_definition->getName();
    if ($table_name === 'polly_synthesis_task') {
      switch ($field_name) {
        case 'content_hash':
        case 'request_hash':
        case 'task_id':
        case 'created':
          $this->addSharedTableFieldIndex($storage_definition, $schema, TRUE);
          break;
      }
    }

    return $schema;
  }

}
