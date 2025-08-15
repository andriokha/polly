<?php

declare(strict_types=1);

namespace Drupal\polly\Form;

use Drupal\aws\AwsClientFactoryInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\ConfigTarget;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;
use Drupal\polly\AwsClientTrait;
use Drupal\polly\Lexicon\Lexicon;
use Drupal\polly\Lexicon\LexiconManager;
use Drupal\polly\Voice\VoiceManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Allows customization of the lexicon settings.
 */
class LexiconSettingsForm extends ConfigFormBase {

  use AutowireTrait;
  use AwsClientTrait;

  /**
   * Creates the form.
   *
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
  protected function getEditableConfigNames() {
    return ['polly.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'polly_lexicon_settings';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildForm($form, $form_state);

    if (!$this->hasPollyClient()) {
      $context = [':link' => Url::fromRoute('aws.overview')->toString()];
      $this->messenger()
        ->addWarning($this->t('You need to <a href=":link">configure an AWS profile</a> before you can configure Polly lexicons.', $context));
      return $form;
    }

    $lexicons = [];
    // Map the lexicons by language code, ignoring any country.
    foreach ($this->lexiconManager->getLexicons() as $lexicon) {
      [$language] = explode('-', $lexicon->getLanguageCode(), 2);
      $lexicons[$language][$lexicon->getName()] = $lexicon;
    }

    if (!$lexicons) {
      $context = [':link' => 'https://docs.aws.amazon.com/polly/latest/dg/managing-lexicons-console-upload.html'];
      $form['empty_message']['#markup'] = $this->t("If you <a href=\":link\">create a lexicon</a> you can configure it here.", $context);
      return $form;
    }

    $form['#attached']['library'][] = 'polly/admin-settings-lexicons';

    $form['lexicons'] = [
      '#type' => 'vertical_tabs',
      '#title' => $this->t("Lexicons"),
    ];

    foreach ($lexicons as $language => $language_lexicons) {
      $form['lexicons'][$language] = $this->buildLexiconTable($language, $language_lexicons);
    }

    $form['actions']['#type'] = 'actions';
    $form['actions']['refresh'] = [
      '#type' => 'submit',
      '#value' => $this->t('Refresh lexicons'),
      '#submit' => [[static::class, 'refreshCallback']]
    ];

    return $form;
  }

  /**
   * Builds the lexicon ordering table for a language within a details element.
   *
   * @param string $language
   *   The language code, eg. 'en'.
   * @param array<string, \Drupal\polly\Lexicon\Lexicon> $language_lexicons
   *   An associative array of lexicons keyed by lexicon name.
   *
   * @return mixed[]
   *   The form array.
   */
  protected function buildLexiconTable(string $language, array $language_lexicons): array {
    $language_names = $this->voiceManager->getAllLanguageNames();

    $element = [
      '#type' => 'details',
      '#title' => $language_names[$language],
      '#group' => 'lexicons',
    ];

    $tabledrag_group = "lexicons-$language";

    $element['lexicons'] = [
      '#type' => 'table',
      '#id' => $tabledrag_group,
      '#header' => [
        [
          'data' => ['#markup' => $this->t("Lexicon")],
          'class' => ['tabledrag-hide'],
        ],
        [
          'data' => ['#markup' => $this->t("Status")],
          'class' => ['tabledrag-hide'],
        ],
        $this->t("Weight"),
      ],
      '#tabledrag' => [[
        'action' => 'order',
        'relationship' => 'sibling',
        'group' => $tabledrag_group,
      ]],
      '#config_target' => new ConfigTarget('polly.settings', "lexicons.$language", toConfig: function (array $values): array {
        // Remove the enabled and disabled header rows from the returned values.
        unset($values['_enabled'], $values['_disabled']);
        // Remove lexicons that are set to disabled.
        $values = array_filter($values, fn (array $lexicon): bool => $lexicon['status'] === '1');
        // Sort by weight.
        uasort($values, fn (array $a, array $b): int => $a['weight'] <=> $b['weight']);
        // Return as a sequence.
        return array_keys($values);
      }),
      '#attributes' => ['data-polly-lexicon-table' => TRUE],
    ];

    // Underscores aren't allowed in lexicon names.
    $element['lexicons']['_enabled'] = $this->buildHeaderRow(TRUE);

    // Sort the lexicons by configured weight. Push any lexicons without a
    // configured weight to the bottom of the list.
    $weights = array_flip($this->config('polly.settings')->get("lexicons.$language") ?? []);
    $get_weight = fn (Lexicon $lexicon): int => $weights[$lexicon->getName()] ?? -PHP_INT_MAX;
    uasort($language_lexicons, fn (Lexicon $a, Lexicon $b): int => $get_weight($a) <=> $get_weight($b));

    $weight = 0;
    foreach (array_intersect_key($language_lexicons, $weights) as $lexicon) {
      $element['lexicons'][$lexicon->getName()] = $this->buildLexiconRow($lexicon, TRUE, $language, $tabledrag_group, $weight++);
    }

    $element['lexicons']['_disabled'] = $this->buildHeaderRow(FALSE);

    foreach (array_diff_key($language_lexicons, $weights) as $lexicon) {
      $element['lexicons'][$lexicon->getName()] = $this->buildLexiconRow($lexicon, FALSE, $language, $tabledrag_group, $weight++);
    }

    return $element;
  }

  /**
   * Builds the 'Enabled' or 'Disabled' row.
   *
   * @param bool $status
   *   If TRUE this is an enabled row; otherwise a disabled row.
   *
   * @return mixed[]
   *   The row render array.
   */
  protected function buildHeaderRow(bool $status): array {
    $row['#attributes']['data-polly-lexicon-status'] = $status ? '1' : '0';
    $row[] = [
      '#plain_text' => $status ? $this->t("Enabled") : $this->t("Disabled"),
      '#wrapper_attributes' => [
        'colspan' => 5,
        'class' => ['region-title'],
      ],
    ];
    return $row;
  }

  /**
   * Builds a draggable row for a lexicon.
   *
   * @param \Drupal\polly\Lexicon\Lexicon $lexicon
   *   The lexicon.
   * @param bool $status
   *   The current status.
   * @param string $language
   *   The language code.
   * @param string $tabledrag_group
   *   The tabledrag group
   * @param int $weight
   *   The current weight.
   *
   * @return mixed[]
   *   The row form array.
   */
  protected function buildLexiconRow(Lexicon $lexicon, bool $status, string $language, string $tabledrag_group, int $weight): array {
    $row['#attributes']['class'][] = 'draggable';

    // The table sorts within an entire language, but some lexicons might be
    // limited to a specific country, eg. 'en-US'. Make sure that's indicated
    // on the label.
    $countries = $this->voiceManager->getAllCountryNames();
    if ($language === $lexicon->getLanguageCode()) {
      $label = $lexicon->getName();
    }
    else {
      [, $country] = explode('-', $lexicon->getLanguageCode(), 2);
      $context = [
        '@lexicon' => $lexicon->getName(),
        '%country' => $countries[$country],
      ];
      $label = $this->t("@lexicon (%country only)", $context);
    }
    $row['name'] = ['#markup' => $label];

    $row['status'] = [
      '#type' => 'select',
      '#title' => $this->t("Status for @label", ['@label' => $lexicon->getName()]),
      '#title_display' => 'invisible',
      '#default_value' => $status ? 1 : 0,
      '#options' => [
        1 => $this->t("Enabled"),
        0 => $this->t("Disabled"),
      ],
      '#attributes' => [
        'class' => ['tabledrag-hide'],
        'data-polly-lexicon-status-field' => TRUE,
      ],
    ];

    $row['weight'] = [
      '#type' => 'textfield',
      '#title' => $this->t("Weight for @label", ['@label' => $lexicon->getName()]),
      '#title_display' => 'invisible',
      '#attributes' => ['class' => [$tabledrag_group]],
      '#default_value' => $weight,
    ];

    return $row;
  }

  /**
   * Handles a submission via the 'Refresh lexicons' button.
   *
   * @param array $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function refresh(array &$form, FormStateInterface $form_state): void {
    $this->lexiconManager->clearCache();
    $this->messenger()->addMessage($this->t("Refreshed lexicon data."));
    $form_state->setRebuild();
  }

  /**
   * Provides a static wrapper for static::refresh().
   *
   * @see self::refresh()
   */
  public static function refreshCallback(array &$form, FormStateInterface $form_state): void {
    $form_object = \Drupal::classResolver(static::class);
    assert($form_object instanceof LexiconSettingsForm);
    $form_object->refresh($form, $form_state);
  }

}
