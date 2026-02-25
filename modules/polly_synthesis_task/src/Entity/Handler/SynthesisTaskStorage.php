<?php

declare(strict_types=1);

namespace Drupal\polly_synthesis_task\Entity\Handler;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorage;
use Drupal\Core\Utility\Error as CoreError;
use Drupal\polly\Exception\AggregateException;
use Drupal\polly\SynthesisTask\SynthesisTaskManager;
use Drupal\polly\Utility\Error;
use Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use function \iter\func\method;
use function iter\func\property;

/**
 * Provides the storage handler for the Synthesis Task entity.
 */
class SynthesisTaskStorage extends SqlContentEntityStorage implements SynthesisTaskStorageInterface {

  // @phpstan-ignore property.uninitializedReadonly
  protected readonly ConfigFactoryInterface $configFactory;

  // @phpstan-ignore property.uninitializedReadonly
  protected readonly LoggerInterface $logger;

  // @phpstan-ignore property.uninitializedReadonly
  protected readonly SynthesisTaskManager $taskManager;

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    $storage = parent::createInstance($container, $entity_type);
    // @phpstan-ignore property.readOnlyAssignNotInConstructor
    $storage->configFactory = $container->get('config.factory');
    // @phpstan-ignore property.readOnlyAssignNotInConstructor
    $storage->logger = $container->get('logger.channel.polly_synthesis_task');
    // @phpstan-ignore property.readOnlyAssignNotInConstructor
    $storage->taskManager = $container->get(SynthesisTaskManager::class);
    return $storage;
  }

  /**
   * {@inheritdoc}
   */
  public function loadByRequestHash(string $hash): ?SynthesisTaskInterface {
    assert(strlen($hash) === 64);

    $results = $this->entityTypeManager->getStorage($this->entityType->id())
      ->loadByProperties(['request_hash' => $hash]);
    return $results ? current($results) : NULL; // @phpstan-ignore return.type
  }

  /**
   * {@inheritdoc}
   */
  public function getDrupalIdsFromTaskIds(array $task_ids, array $statuses = []): array {
    if (!$task_ids) {
      return [];
    }
    $query = $this->entityTypeManager->getStorage('polly_synthesis_task')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('task_id', $task_ids, 'IN');
    if ($statuses) {
      $query->condition('status', array_map(property('value'), $statuses), 'IN');
    }
    return array_values($query->execute());
  }

  /**
   * {@inheritdoc}
   *
   * @param list<\Drupal\polly_synthesis_task\Entity\SynthesisTaskInterface> $entities
   */
  public function delete(array $entities): void {
    parent::delete($entities);
    $config = $this->configFactory->get('polly_synthesis_task.settings');
    if (!$config->get('auto_delete_s3_object')) {
      return;
    }
    try {
      // @phpstan-ignore argument.type
      $this->taskManager->deleteByUrls(array_map(method('getOutputUri'), $entities));
    }
    catch (AggregateException $e) {
      Error::logExceptions($this->logger, $e, "Error trying to delete S3 object with entity. " . CoreError::DEFAULT_ERROR_MESSAGE);
    }
  }

}
