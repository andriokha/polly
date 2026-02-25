<?php

declare(strict_types=1);

namespace Drupal\polly\Form;

use Aws\Exception\AwsException;
use Drupal\aws\AwsClientFactoryInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\ConfigTarget;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\Core\Utility\Error;
use Drupal\polly\AwsClientTrait;
use Drupal\polly\Voice\VoiceEngine;
use Drupal\polly\Voice\VoiceManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Configure Polly settings for this site.
 */
final class SettingsForm extends ConfigFormBase {

  use AutowireTrait;
  use AwsClientTrait;

  /**
   * Creates the form.
   *
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler service.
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
    protected readonly ModuleHandlerInterface $moduleHandler,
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
      '#options' => VoiceEngine::options(),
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
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildForm($form, $form_state);
    $this->addDefaultsForm($form);
    if (!$this->hasPollyClient()) {
      $context = [':link' => Url::fromRoute('aws.overview')->toString()];
      $this->messenger()
        ->addWarning($this->t('You need to <a href=":link">configure an AWS profile</a> before you can configure preferred countries.', $context));
      return $form;
    }

    try {
      $this->addPreferredCountriesForm($form);
    }
    catch (AwsException $e) {
      Error::logException($this->logger('polly'), $e);
      if ($this->moduleHandler->moduleExists('dblog') && $this->currentUser()->hasPermission('access site reports')) {
        $context = [':url' => Url::fromRoute('dblog.overview')->toString()];
        $message = $this->t('There was an error reading data from the API. <a href=":url">See the log</a> for details.', $context);
      }
      else {
        $message = $this->t('There was an error reading data from the API.');
      }
      $this->messenger()->addError($message);
    }
    return $form;
  }

}
