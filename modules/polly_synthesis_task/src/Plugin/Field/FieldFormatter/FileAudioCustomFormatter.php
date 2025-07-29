<?php

declare(strict_types=1);

namespace Drupal\polly_synthesis_task\Plugin\Field\FieldFormatter;

use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\EntityReferenceFieldItemListInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\Plugin\Field\FieldFormatter\EntityReferenceFormatterBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\file\FileInterface;
use Drupal\file\Plugin\Field\FieldFormatter\FileAudioFormatter;
use Drupal\file\Plugin\Field\FieldFormatter\FileMediaFormatterInterface;

/**
 * Plugin implementation of the 'Custom audio player (Polly)' formatter.
 */
#[FieldFormatter(
  id: self::PLUGIN_ID,
  label: new TranslatableMarkup('Custom audio player (Polly)'),
  field_types: [
    'file',
  ],
  weight: 20,
)]
final class FileAudioCustomFormatter extends EntityReferenceFormatterBase implements FileMediaFormatterInterface {

  /**
   * The plugin ID.
   *
   * @var string
   */
  public const PLUGIN_ID = 'polly_synthesis_task_file_audio_custom';

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    assert($items instanceof EntityReferenceFieldItemListInterface);
    $element = [];
    foreach ($this->getEntitiesToView($items, $langcode) as $file) {
      assert($file instanceof FileInterface);
      $mime_type = $file->getMimeType();
      if ($mime_type !== NULL && static::mimeTypeApplies($mime_type)) {
        $element[] = [
          '#type' => 'component',
          '#component' => 'polly_synthesis_task:audio-custom',
          '#props' => [
            'url' => $file->createFileUrl(),
            'type' => $mime_type,
          ],
        ];
      }
    }
    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public static function getMediaType() {
    return 'audio';
  }

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(FieldDefinitionInterface $field_definition) {
    return FileAudioFormatter::isApplicable($field_definition);
  }

  /**
   * Check if given MIME type applies to the media type of the formatter.
   *
   * @param string $mime_type
   *   The complete MIME type.
   *
   * @return bool
   *   TRUE if the MIME type applies, FALSE otherwise.
   *
   * @see \Drupal\file\Plugin\Field\FieldFormatter\FileMediaFormatterBase::mimeTypeApplies()
   */
  protected static function mimeTypeApplies($mime_type) {
    [$type] = explode('/', $mime_type, 2);
    return $type === static::getMediaType();
  }

}
