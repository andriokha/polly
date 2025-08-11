<?php

declare(strict_types=1);

namespace Drupal\polly\Form;

use Drupal\aws\AwsClientFactoryInterface;
use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\ConfigTarget;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Element;
use Drupal\Core\Url;
use Drupal\polly\AwsClientTrait;
use Drupal\polly\Voice\VoiceEngine;
use Drupal\polly\Voice\Voice;
use Drupal\polly\Voice\VoiceManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Configure Polly settings for this site.
 *
 * @todo Clean the preferred voices fieldset up, it's unwieldy.
 * @todo Move languages that are currently in use higher up in lists?
 */
final class SettingsForm extends ConfigFormBase {

  use AutowireTrait;
  use AwsClientTrait;

  /**
   * Creates the form.
   *
   * @param \Drupal\polly\Voice\VoiceManagerInterface $voiceManager
   *   The voice manager.
   * @param \Drupal\aws\AwsClientFactoryInterface $client_factory
   *   The client factory.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typedConfigManager
   *   The typed config manager.
   */
  public function __construct(
    protected readonly VoiceManagerInterface $voiceManager,
    #[Autowire(service: 'aws.client_factory')]
    AwsClientFactoryInterface $client_factory,
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typedConfigManager,
  ) {
    parent::__construct($config_factory, $typedConfigManager);
    $this->setAwsClientFactory($client_factory);
  }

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
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'polly_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['polly.settings'];
  }

  /**
   * Adds the defaults form elements.
   *
   * @param array $form
   *   The form array.
   *
   * @todo Add AJAX description of where files will be uploaded.
   */
  protected function addDefaultsForm(array &$form): void {
    $form['defaults'] = [
      '#type' => 'fieldset',
      '#title' => $this->t("Defaults"),
      '#description' => $this->t("These settings will be used if not explicitly overridden."),
    ];

    $context = [
      ':url' => 'https://docs.aws.amazon.com/polly/latest/dg/voice-engines-polly.html',
      ':pricing_url' => 'https://aws.amazon.com/polly/pricing/',
    ];
    $form['defaults']['engine'] = [
      '#type' => 'select',
      '#title' => $this->t("Voice engine"),
      '#options' => $this->getEngineOptions(),
      '#config_target' => 'polly.settings:defaults.engine',
      '#description' => $this->t("Refer to the documentation for details on <a href=\":url\">voice engines</a> and <a href=\":pricing_url\">pricing</a>.", $context),
    ];

    $form['defaults']['output_format'] = [
      '#type' => 'select',
      '#title' => $this->t("Output format"),
      '#options' => [
        'json' => $this->t("JSON"),
        'mp3' => $this->t("mp3"),
        'ogg_vorbis' => $this->t("Ogg Vorbis"),
        'pcm' => $this->t("PCM")
      ],
      '#config_target' => 'polly.settings:defaults.output_format',
    ];

    $form['defaults']['s3_bucket'] = [
      '#type' => 'textfield',
      '#title' => $this->t("S3 bucket"),
      '#config_target' => 'polly.settings:defaults.s3_bucket',
      '#maxlength' => 63,
    ];

    $form['defaults']['s3_key_prefix'] = [
      '#type' => 'textfield',
      '#title' => $this->t("S3 key prefix"),
      '#config_target' => 'polly.settings:defaults.s3_key_prefix',
      '#maxlength' => 1024,
    ];
  }

  /**
   * Adds the preferred countries form elements.
   *
   * @param array $form
   *   The form array.
   */
  protected function addPreferredCountriesForm(array &$form): void {
    $form['preferred_countries'] = [
      '#type' => 'vertical_tabs',
      '#title' => $this->t("Preferred countries"),
      '#tree' => TRUE,
      '#description' => $this->t("For languages with multiple countries, choose your order of preference (countries towards the top will be preferred). Not all engines support all languages or genders."),
      '#weight' => 10,
    ];

    // Create a mapping from short language code to an array of country codes
    // keyed by long langcode.
    $map = [];
    foreach ($this->voiceManager->getAllLanguageCodes() as $long_langcode) {
      $pieces = explode('-', $long_langcode, 2);
      if (count($pieces) > 1) {
        [$langcode, $country] = $pieces;
        $map[$langcode][$long_langcode] = $country;
      }
    }

    $config = $this->config('polly.settings');
    $language_names = $this->voiceManager->getAllLanguageNames();
    $countries = $this->voiceManager->getAllCountryNames();

    foreach ($map as $short_langcode => $country_codes) {
      if (count($country_codes) > 1) {
        // Get the configured country weights for the language, keyed by long langcode.
        $weights = array_flip($config->get('preferred_countries.' . $short_langcode));
        // Sort the countries by their weights.
        uksort($country_codes, fn (string $a, string $b):int => $weights[$a] <=> $weights[$b]);

        $label = $language_names[$short_langcode] ?? $short_langcode;
        $form['preferred_countries'][$short_langcode] = [
          '#type' => 'details',
          '#title' => $label,
          '#group' => 'preferred_countries',
        ];

        $tabledrag_group = 'preferred-countries-' . $short_langcode;
        $form['preferred_countries'][$short_langcode]['table'] = [
          '#header' => [$label, $this->t("Weight")],
          '#title' => $label,
          '#type' => 'table',
          '#tabledrag' => [[
            'action' => 'order',
            'relationship' => 'sibling',
            'group' => $tabledrag_group,
          ]],
          '#config_target' => new ConfigTarget('polly.settings', "preferred_countries.$short_langcode", toConfig: function ($values) {
            uasort($values, fn (array $a, array $b): int => $a['weight'] <=> $b['weight']);
            return array_keys($values);
          }),
        ];

        $options = array_map(fn (string $country_code): string|\Stringable => $countries[$country_code] ?? $country_code, $country_codes);
        foreach ($options as $long_langcode => $country_label) {
          $row['#attributes']['class'][] = 'draggable';
          $row['title']['#plain_text'] = $country_label;
          $row['weight'] = [
            '#type' => 'textfield',
            '#title' => $this->t("Weight for @label", ['@label' => $country_label]),
            '#title_display' => 'invisible',
            '#default_value' => $weights[$long_langcode],
            '#attributes' => ['class' => [$tabledrag_group]],
          ];
          $form['preferred_countries'][$short_langcode]['table'][$long_langcode] = $row;
        }
      }
    }
  }

  /**
   * Adds the preferred voices form elements.
   *
   * @param array $form
   *   The form array.
   */
  protected function addPreferredVoicesForm(array &$form): void {
    $form['preferred_voices'] = [
      '#type' => 'vertical_tabs',
      '#tree' => TRUE,
      '#title' => $this->t("Preferred voices"),
      '#attached' => [
        'library' => ['polly/admin-settings'],
      ],
      '#weight' => 20,
    ];

    foreach ($this->getEngineOptions() as $engine_id => $engine_label) {
      $form['preferred_voices'][$engine_id] = [
        '#type' => 'details',
        '#title' => $engine_label,
        '#group' => 'preferred_voices',
      ];

      // Create a mapping from long langcode to an array of voices.
      $voice_map = [];
      $voices = $this->voiceManager->getVoices(VoiceEngine::from($engine_id));
      foreach ($voices as $voice) {
        foreach ($voice->getAllLanguageCodes() as $long_langcode) {
          $voice_map[$long_langcode][$voice->getId()] = $voice;
        }
      }
      // Remove any that have only one voice.
      $voice_map = array_filter($voice_map, fn (array $map_voices): bool => count($map_voices) > 1);
      // Sort the voices by name.
      foreach ($voice_map as $long_langcode => $voices) {
        uasort($voice_map[$long_langcode], fn (Voice $a, Voice $b): int => $a->getId() <=> $b->getId());
      }

      // Build labels for the voices that include demo buttons.
      // @todo Clean up this quick and dirty approach.
      $language_names = $this->voiceManager->getAllLanguageNames();
      $countries = $this->voiceManager->getAllCountryNames();
      $long_langcode_labels = [];
      foreach ($voice_map as $long_langcode => $voices) {
        $get_voice_label = function (Voice $voice) use ($engine_id, $long_langcode): MarkupInterface {
          $build = [
            '#markup' => new FormattableMarkup('@id (@gender) ', [
              '@id' => $voice->getId(),
              '@gender' => $voice->getGender(),
            ]),
            [
              '#type' => 'html_tag',
              '#tag' => 'div',
              '#attributes' => [
                'class' => ['polly-voice-demo'],
                'data-polly-engine' => $engine_id,
                'data-polly-language' => $long_langcode,
                'data-polly-voice' => $voice->getId(),
              ]
            ]
          ];
          return \Drupal::service('renderer')->render($build);
        };

        $pieces = explode('-', $long_langcode, 2);
        $label = $language_names[$pieces[0]] ?? $pieces[0];
        $long_langcode_labels[$long_langcode] = $label;
        if (count($pieces) > 1) {
          $context = [
            '@language' => $label,
            '@country' => $countries[$pieces[1]] ?? [$pieces[1]],
          ];
          $label = new FormattableMarkup('@language (@country)', $context);
        }

        $form['preferred_voices'][$engine_id][$long_langcode][0] = [
          '#title' => $label,
          '#type' => 'radios',
          '#options' => array_map($get_voice_label, $voices),
          '#config_target' => "polly.settings:preferred_voices.$engine_id.$long_langcode",
        ];

        $form['preferred_voices'][$engine_id][$long_langcode][1]['demo_text'] = [
          '#attributes' => [
            'data-polly-demo-text' => TRUE,
            'data-polly-language' => $long_langcode,
            'data-polly-engine' => $engine_id,
          ],
          '#type' => 'textarea',
          '#rows' => 1,
          '#resizable' => 'both',
          '#title' => $this->t("Demo text"),
        ];
        $form['preferred_voices'][$engine_id][$long_langcode][1]['demo_text']['#default_value'] = self::DEMO_TEXT[$pieces[0]] ?? '';
      }
      asort($long_langcode_labels, SORT_NATURAL | SORT_FLAG_CASE);
      $weights = array_flip(array_keys($long_langcode_labels));
      foreach (Element::children($form['preferred_voices'][$engine_id]) as $long_langcode) {
        $form['preferred_voices'][$engine_id][$long_langcode]['#weight'] = $weights[$long_langcode];
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildForm($form, $form_state);
    $this->addDefaultsForm($form);
    if (!$this->hasPollyClient()) {
      $context = [':link' => Url::fromRoute('aws.overview')->toString()];
      $this->messenger()
        ->addWarning($this->t('You need to <a href=":link">configure an AWS profile</a> before you can configure Polly voices.', $context));
      return $form;
    }

    $this->addPreferredCountriesForm($form);
    $this->addPreferredVoicesForm($form);
    return $form;
  }

  /**
   * Gets the possible voice engines as an options list.
   *
   * @return array<string, string|\Stringable>
   */
  protected function getEngineOptions(): array {
    return [
      VoiceEngine::Standard->value => t("Standard"),
      VoiceEngine::Neural->value => t("Neural"),
      VoiceEngine::Generative->value => t("Generative"),
      VoiceEngine::LongForm->value => t("Long-form"),
    ];
  }

}
