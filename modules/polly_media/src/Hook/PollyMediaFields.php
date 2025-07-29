<?php

declare(strict_types=1);

namespace Drupal\polly_media\Hook;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\entity\BundleFieldDefinition;
use Drupal\link\LinkItemInterface;
use Drupal\media\MediaTypeInterface;
use Drupal\polly_media\Plugin\Field\ComputedOutputUri;
use Drupal\polly_media\Plugin\media\Source\SynthesisTask;

/**
 * Provides field support for Polly source media entities.
 */
class PollyMediaFields implements ContainerInjectionInterface {

  use AutowireTrait;

  /**
   * Creates the object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_entity_bundle_field_info().
   *
   * Adds a computed link field that just relays the synthesis task output URI.
   * It lets you use existing formatters that aren't aware of this module, but
   * the formatter won't be able to show metadata such as current status.
   */
  #[Hook('hook_entity_bundle_field_info')]
  function entityBundleFieldInfo(EntityTypeInterface $entity_type, string $bundle, array $base_field_definitions): array {
    if ($entity_type->id() !== 'media') {
      return [];
    }
    $media_type_storage = $this->entityTypeManager->getStorage('media_type');
    $media_type = $media_type_storage->load($bundle);
    if (!$media_type) {
      // This is a new media type that hasn't been saved yet.
      return [];
    }
    assert($media_type instanceof MediaTypeInterface);
    $source = $media_type->getSource();
    if ($source->getPluginId() !== SynthesisTask::PLUGIN_ID) {
      return [];
    }

    $definitions['polly_output_uri'] = BundleFieldDefinition::create('link')
      ->setLabel("Audio URL")
      ->setComputed(TRUE)
      ->setClass(ComputedOutputUri::class)
      ->setSetting('title', DRUPAL_DISABLED)
      ->setSetting('link_type', LinkItemInterface::LINK_EXTERNAL)
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);
    return $definitions;
  }

}
