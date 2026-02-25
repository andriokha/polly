<?php

declare(strict_types=1);

namespace Drupal\polly\Lexicon;

use Drupal\aws\AwsClientFactoryInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\polly\AwsClientTrait;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use function iter\map;
use function iter\reindex;
use function iter\toArrayWithKeys;

/**
 * Supports using Polly lexicons.
 */
class LexiconManager {

  use AwsClientTrait;

  /**
   * The cache key for the ListLexicons API call.
   *
   * @var string
   */
  protected const CACHE_KEY_GET_LEXICONS = 'polly_api_get_lexicons';

  /**
   * Creates the lexicon manager.
   *
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache
   *   The API cache.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\aws\AwsClientFactoryInterface $client_factory
   *   The AWS client factory.
   */
  public function __construct(
    protected readonly CacheBackendInterface $cache,
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly TimeInterface $time,
    #[Autowire(service: 'aws.client_factory')]
    AwsClientFactoryInterface $client_factory,
  ) {
    $this->setAwsClientFactory($client_factory);
  }

  /**
   * Gets all available Polly lexicons.
   *
   * @return array<string, Lexicon>
   *   An associative array of lexicons keyed by name.
   *
   * @throws \Drupal\polly\Exception\NoAwsClientException
   * @throws \Aws\Exception\AwsException
   */
  public function getLexicons(): array {
    $cache = $this->cache->get(static::CACHE_KEY_GET_LEXICONS);
    if ($cache) {
      return $cache->data;
    }
    $results = $this->getPollyClient()->listLexicons();
    // @see https://docs.aws.amazon.com/polly/latest/dg/API_GetLexicon.html#API_GetLexicon_ResponseSyntax
    // Key by name.
    $lexicon_data = reindex(fn (array $lexicon): string => $lexicon['Name'], $results->get('Lexicons'));
    $create_lexicon = fn(array $lexicon): Lexicon => new Lexicon($lexicon['Name'], $lexicon['Attributes']['LanguageCode']);
    $lexicons = toArrayWithKeys(map($create_lexicon, $lexicon_data));
    $expiration = $this->time->getRequestTime() + $this->getCacheDuration();
    $this->cache->set(static::CACHE_KEY_GET_LEXICONS, $lexicons, $expiration);
    return $lexicons;
  }

  /**
   * Get lexicons configured to be used with the given language code.
   *
   * @param string $language_code
   *   Either a bare language code, or a language and country code pair.
   *
   * @return list<\Drupal\polly\Lexicon\Lexicon>
   *   An indexed array of at most five active lexicons.
   */
  public function getActiveLexicons(string $language_code): array {
    $config = $this->getConfig();
    if (!$config) {
      return [];
    }

    [$language] = explode('-', $language_code, 2);
    if (!$config[$language]) {
      return [];
    }
    $lexicons = $this->getLexicons();
    $active = array_intersect_key($lexicons, array_flip($config[$language]));
    $matches_language = fn(Lexicon $lexicon): bool
      => $lexicon->getLanguageCode() === $language
        || str_starts_with($lexicon->getLanguageCode(), "$language-");
    $matching = array_filter($active, $matches_language);
    // There's a maximum of five lexicons that can be applied at once.
    return array_values(array_slice($matching, 0, 5));
  }

  /**
   * Clears the lexicon API cache.
   */
  public function clearCache(): void {
    $this->cache->delete(static::CACHE_KEY_GET_LEXICONS);
  }

  /**
   * Gets lexicon config.
   *
   * @return array<string, non-empty-list<string>>
   *   An associative array keyed by just language code (eg. 'en') of indexed
   *   arrays of lexicon names.
   */
  protected function getConfig(): array {
    return $this->configFactory->get('polly.settings')->get('lexicons');
  }

  /**
   * Returns the lexicon API cache duration in seconds.
   */
  protected function getCacheDuration(): int {
    return $this->configFactory->get('polly.settings')
      ->get('api_cache_duration') ?? 21600;
  }

}
