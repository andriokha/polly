<?php

declare(strict_types=1);

namespace Drupal\polly\Form;

use Drupal\aws\AwsClientFactoryInterface;
use Drupal\Component\Render\FormattableMarkup;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Render\ElementInfoManagerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;
use Drupal\Core\Utility\Error;
use Drupal\polly\AwsClientTrait;
use Drupal\polly\Lexicon\LexiconManager;
use Drupal\polly\Synthesis\CachingFileSynthesizer;
use Drupal\polly\Voice\Voice;
use Drupal\polly\Voice\VoiceEngine;
use Drupal\polly\Voice\VoiceManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows admins to set preferred voices for language/country pairs.
 *
 * @todo If language is enabled, put any enabled languages at the top of the
 *   list in order; otherwise put the current site language at the top.
 *   Similarly, order countries by their weight in preferred_countries.
 * @todo Persist the last thing the user entered to test a voice.
 */
class VoiceSettingsForm extends ConfigFormBase {

  use AutowireTrait;
  use AwsClientTrait;

  /**
   * Default demo text keyed by language code.
   *
   * @var array<string, string>
   */
  protected const DEMO_TEXT = [
    'en' => 'Please call Stella. Ask her to bring these things with her from the store: Six spoons of fresh snow peas, five thick slabs of blue cheese, and maybe a snack for her brother Bob.',
    'es' => 'El Viento del Norte y el Sol discutían por saber quién era el más fuerte de los dos. Mientras discutían, se acercó un viajero cubierto en un cálido abrigo.',
  ];

  /**
   * Creates the form.
   *
   * @param \Drupal\Core\Render\ElementInfoManagerInterface $elementInfoManager
   *   The element info manager.
   * @param \Drupal\polly\Synthesis\CachingFileSynthesizer $synthesizer
   *   The demo voice synthesizer.
   * @param \Drupal\polly\Voice\VoiceManagerInterface $voiceManager
   *   The voice manager.
   * @param \Drupal\polly\Lexicon\LexiconManager $lexiconManager
   *   The lexicon manager.
   * @param \Drupal\aws\AwsClientFactoryInterface $client_factory
   *   The client factory.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Messenger\MessengerInterface $messenger
   *   The messenger service.
   * @param \Drupal\Core\StringTranslation\TranslationInterface
   *   The translation service.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typed_config_manager
   *   The typed config manager.
   */
  public function __construct(
    #[Autowire(service: 'polly.demo.synthesizer')]
    protected readonly CachingFileSynthesizer $synthesizer,
    protected readonly ElementInfoManagerInterface $elementInfoManager,
    protected readonly VoiceManagerInterface $voiceManager,
    protected readonly LexiconManager $lexiconManager,
    #[Autowire(service: 'aws.client_factory')]
    AwsClientFactoryInterface $client_factory,
    ConfigFactoryInterface $config_factory,
    MessengerInterface $messenger,
    TranslationInterface $string_translation,
    TypedConfigManagerInterface $typed_config_manager,
  ) {
    parent::__construct($config_factory, $typed_config_manager);
    $this->setAwsClientFactory($client_factory);
    $this->setMessenger($messenger);
    $this->setStringTranslation($string_translation);
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['polly.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'polly_voice_settings';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildForm($form, $form_state);

    if (!$this->hasPollyClient()) {
      $context = [':link' => Url::fromRoute('aws.overview')->toString()];
      $this->messenger()
        ->addWarning($this->t('You need to <a href=":link">configure an AWS profile</a> before you can configure Polly voices.', $context));
      return $form;
    }

    $form['preferred_voices'] = [
      '#type' => 'vertical_tabs',
      '#title' => $this->t("Preferred voices"),
      '#attached' => [
        'library' => ['polly/admin-settings'],
      ],
    ];

    $countries = $this->voiceManager->getAllCountryNames();
    $get_country_name = function (string $long_langcode) use ($countries): string {
      if ($long_langcode === 'arb') {
        return (string) $this->t("Standard", [], ['context' => 'dialect of Arabic']);
      }
      return (string) $countries[explode('-', $long_langcode, 2)[1]];
    };

    $form['#tree'] = TRUE;
    foreach (VoiceEngine::options() as $engine_id => $engine_label) {
      $form[$engine_id] = [
        '#type' => 'details',
        '#title' => $engine_label,
        '#group' => 'preferred_voices',
      ];

      // Create a mapping from long langcode to an array of voices.
      $voice_map = [];
      $voices = $this->voiceManager->getVoices(VoiceEngine::from($engine_id));
      foreach ($voices as $voice) {
        foreach ($voice->getAllLanguageCodes() as $long_langcode) {
          $pieces = explode('-', $long_langcode, 2);
          $language = $pieces[0];
          // Special-case 'arb' as being part of the 'ar' language. I'm not sure
          // why they don't share the same code.
          if ($language === 'arb') {
            $language = 'ar';
          }
          $voice_map[$language][$long_langcode][$voice->getId()] = $voice;
        }
      }

      // Remove any that have only one voice: there's no choice to be made.
      foreach ($voice_map as $language => $language_data) {
        $voice_map[$language] = array_filter($language_data, fn (array $map_voices): bool => count($map_voices) > 1);
      }
      $voice_map = array_filter($voice_map);

      // Sort everything.

      foreach ($voice_map as $language => $country_data) {
        // Sort the voices by name.
        foreach ($voice_map[$language] as $long_langcode => $voice_data) {
          uasort($voice_map[$language][$long_langcode], fn (Voice $a, Voice $b): int => $a->getId() <=> $b->getId());
        }
        // Sort the countries by name.
        // @todo Sort by preferred country weight.
        uksort($voice_map[$language], fn (string $a, string $b): int => strcmp($get_country_name($a), $get_country_name($b)));
      }
      // Sort the languages by name.
      $language_names = $this->voiceManager->getAllLanguageNames();
      uksort($voice_map, fn (string $a, string $b): int => strcmp((string) $language_names[$a], (string) $language_names[$b]));

      foreach ($voice_map as $language => $country_data) {
        // Wrap each language in a details element for better UX.
        $form[$engine_id][$language] = [
          '#type' => 'details',
          '#title' => $language_names[$language],
          '#attributes' => [
            'data-polly-demo' => TRUE,
            'data-polly-engine' => $engine_id,
            'data-polly-language' => $language,
          ]
        ];

        // Within each language show a table of voices per country.
        foreach ($country_data as $long_langcode => $voices) {
          $get_voice_label = fn(Voice $voice): string => (string) new FormattableMarkup('@id (@gender)', [
            '@id' => $voice->getId(),
            '@gender' => $voice->getGender(),
          ]);

          $pieces = explode('-', $long_langcode, 2);
          $country = $pieces[1] ?? $pieces[0];

          $label = $get_country_name($long_langcode);
          $voice_options = array_map($get_voice_label, $voices);

          $get_aria_label = function (Voice $voice, string $language, string $country) use ($countries, $language_names): TranslatableMarkup {
            $context = [
              '@voice' => $voice->getId(),
              '@language' => $language_names[$language],
            ];
            if ($country === 'arb') {
              $context['@language'] = $this->t("Standard Arabic");
              return $this->t("Demonstrate @voice speaking @language.", $context);
            }
            $context['@country'] = $countries[$country];
            return $this->t("Demonstrate @voice speaking @language from @country.", $context);
          };

          $form[$engine_id][$language][$country]['voice'] = [
            '#title' => $label,
            '#type' => 'radios',
            '#options' => $voice_options,
            '#process' => [
              ...$this->elementInfoManager->getInfoProperty('radios', '#process', []),
              [static::class, 'processVoiceRadios'],
            ],
            '#demo_buttons' => array_map(fn (Voice $voice): array => [
              '#name' => implode('-', ['demo', $engine_id, $long_langcode, $voice->getId()]),
              '#type' => 'submit',
              '#value' => $this->t("Demo"),
              '#submit' => ['::demoButton'],
              '#limit_validation_errors' => [[$engine_id, $language, 'demo_text']],
              // Don't let the button value pollute the submitted configuration.
              '#parents' => ['demo-button'],
              '#attributes' => [
                'data-use-ajax-submit-audio' => TRUE,
                'aria-label' => $get_aria_label($voice, $language, $country),
                'data-polly-engine' => $engine_id,
                'data-polly-language' => $long_langcode,
                'data-polly-voice' => $voice->getId(),
                'class' => ['button', 'button--small'],
              ],
              '#attached' => ['library' => ['core/drupal.ajax', 'core/internal.jquery.form']],
            ], $voices),
            '#config_target' => "polly.settings:preferred_voices.$engine_id.$long_langcode",
          ];
        }

        $form[$engine_id][$language]['demo_text'] = [
          '#attributes' => [
            'data-polly-demo-text' => TRUE,
            'data-polly-language' => $language,
            'data-polly-engine' => $engine_id,
          ],
          '#type' => 'textarea',
          '#rows' => 2,
          '#resizable' => 'both',
          '#title' => $this->t("Demo text"),
          '#default_value' => self::DEMO_TEXT[$language] ?? '',
        ];
      }
    }

    return $form;
  }

  /**
   * Processes the voice radios to add a demo button after each radio.
   */
  public static function processVoiceRadios(&$element, FormStateInterface $form_state, &$complete_form): array {
    foreach (array_keys($element['#options']) as $voice_id) {
      $voice = $element[$voice_id];
      $element[$voice_id] = [
        $voice,
        ['#weight' => $voice['#weight']] + $element['#demo_buttons'][$voice_id],
        '#theme_wrappers' => ['container' => ['#attributes' => ['class' => ['container-inline']]]],
      ];
    }
    return $element;
  }

  /**
   * Handles a demo button submission.
   */
  public function demoButton(array &$form, FormStateInterface $form_state): void {
    [
      'data-polly-engine' => $engine,
      'data-polly-language' => $long_langcode,
      'data-polly-voice' => $voice,
    ] = $form_state->getTriggeringElement()['#attributes'];
    $form_state->setRebuild();
    [$language] = explode('-', $long_langcode);
    $text = $form_state->getValue([$engine, $language, 'demo_text']);
    $response = $this->getResponse($text, $engine, $voice, $long_langcode);
    if ($response) {
      $form_state->setResponse($response);
    }
  }

  /**
   * Creates a response for a specific demo button.
   *
   * @param string $text
   *   The text to synthesize.
   * @param string $engine
   *   The engine to use.
   * @param string $voice
   *   The voice ID of the voice to use.
   * @param string $language_code
   *   The language code.
   *
   * @return \Symfony\Component\HttpFoundation\Response|null
   *   The response, or NULL on error.
   */
  protected function getResponse(string $text, string $engine, string $voice, string $language_code): ?Response {
    $options = [
      'Engine' => $engine,
      'VoiceId' => $voice,
    ];
    try {
      $file = $this->synthesizer->textToFile($text, 0, $language_code, NULL, $options);
    }
    catch (\RuntimeException $e) {
      $context = ['@message' => $e->getMessage()];
      $this->messenger()->addError($this->t("There was an error trying to demonstrate the voice: @message", $context));
      Error::logException($this->logger('polly'), $e);
      return NULL;
    }
    $download_filename = "demo-voice-$voice-$engine-$language_code.mp3";

    $headers = ['Content-Type' => 'audio/mpeg'];
    $response = new BinaryFileResponse($file->getFileUri(), 200, $headers);
    $response->setContentDisposition('attachment', $download_filename);
    return $response;
  }

}
