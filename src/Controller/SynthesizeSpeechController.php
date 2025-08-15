<?php

declare(strict_types=1);

namespace Drupal\polly\Controller;

use Drupal\aws\AwsClientFactoryInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\polly\AwsClientTrait;
use Drupal\polly\Lexicon\LexiconManager;
use Drupal\polly\Voice\VoiceEngine;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use function iter\func\method;

/**
 * Synthesizes speech on demand.
 *
 * It's currently only used on the settings form.
 */
class SynthesizeSpeechController extends ControllerBase {

  use AwsClientTrait;

  /**
   * Creates the controller.
   *
   * @param \Drupal\aws\AwsClientFactoryInterface $client_factory
   *   The AWS client factory.
   * @param \Drupal\polly\Lexicon\LexiconManager $lexiconManager
   *   The lexicon manager.
   */
  public function __construct(
    #[Autowire(service: 'aws.client_factory')]
    AwsClientFactoryInterface $client_factory,
    protected readonly LexiconManager $lexiconManager,
  ) {
    $this->setAwsClientFactory($client_factory);
  }

  /**
   * Returns an mp3 based on the posted data.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The MP3 response.
   *
   * @throws \Aws\Exception\AwsException
   *   On error.
   */
  public function synthesizeSpeech(): Response {
    $text = (string) $_POST['text'];
    $engine = (string) $_POST['engine'];
    $language_code = (string) $_POST['language'];
    $voice_id = (string) $_POST['voice'];

    if (!in_array($engine, VoiceEngine::values(), TRUE)) {
      throw new AccessDeniedHttpException();
    }

    try {
      $client = $this->getPollyClient();
    }
    catch (\RuntimeException $e) {
      throw new ServiceUnavailableHttpException(NULL, $e->getMessage(), $e);
    }

    $options = [
      'Engine' => $engine,
      'LanguageCode' => $language_code,
      'OutputFormat' => 'mp3',
      'Text' => $text,
      'TextType' => 'text',
      'VoiceId' => $voice_id,
    ];

    if ($lexicons = $this->lexiconManager->getActiveLexicons($language_code)) {
      $options['LexiconNames'] = array_map(method('getName'), $lexicons);
    }

    $content = $client->synthesizeSpeech($options)
      ->get('AudioStream')
      ->getContents();
    return new Response($content, 200, ['Content-Type' => 'audio/mpeg']);
  }

}
