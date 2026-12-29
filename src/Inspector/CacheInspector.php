<?php

/*
 * This file is part of the Austral Cache Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\CacheBundle\Inspector;

use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

/**
 * Austral Cache Inspector.
 *
 * Reads the storage of the two pools of cache-bundle, for the administration: the number of entries and the entries,
 * filtered by the beginning of their keys (e.g. CacheTag::forRender('component').'.'). Nothing is read before a call:
 * only when a page shows the cache.
 *
 * - render: the renders (austral_cache.render), a TagAwareAdapter on the pool. The tags of the entries are stored in
 *   entries of their own ("<tag>" followed by TagAwareAdapter::TAGS_PREFIX), which are not counted: an entry whose
 *   tag was invalidated since it was saved (its version of the tag is not the current one) is stale. It stays in the
 *   storage until it is read again (a miss, then saved again) or the pool is cleared: it is listed, marked stale, and
 *   not counted.
 * - result: the results of the Doctrine queries (austral_cache.result).
 *
 * An expired entry is left out. The storages are set by CacheInspectorPass from the pools of FrameworkBundle: the
 * adapters "filesystem" (FilesystemStorage) and "redis" (RedisStorage, phpredis). With the adapter "pool" (a pool of
 * the application), a disabled cache or without FrameworkBundle, a pool is not available: inspect() gives null, as
 * when its storage cannot be read (the error is logged).
 *
 * The values are read to know their metadata (tags, expiration): only the format of serialize() (DefaultMarshaller of
 * symfony/cache, without igbinary) gives them; with another marshaller, the entries are counted and none is stale.
 * Reading a pool costs a read of each of its entries: the limit of inspect() only limits the list.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class CacheInspector
{
  /**
   * Pool of the renders (austral_cache.render).
   */
  public const string RENDER = 'render';

  /**
   * Pool of the results of the Doctrine queries (austral_cache.result).
   */
  public const string RESULT = 'result';

  /**
   * Entries read at a time.
   */
  private const int BATCH = 500;

  /**
   * Class of the values of symfony/cache with their metadata (Symfony\Component\Cache\Traits\ValueWrapper).
   */
  private const string VALUE_WRAPPER = "\xA9";

  /**
   * Keys of the tags of the pools populated before symfony/cache 6.1.
   */
  private const string LEGACY_TAGS_PREFIX = "\0tags\0";

  /**
   * CacheInspector constructor
   *
   * @param CacheStorageInterface|null $render Storage of the pool of the renders, null when it cannot be read
   * @param CacheStorageInterface|null $result Storage of the pool of the results, null when it cannot be read
   * @param LoggerInterface|null       $logger
   */
  public function __construct(
    private readonly ?CacheStorageInterface $render = null,
    private readonly ?CacheStorageInterface $result = null,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * isAvailable
   * The storage of the pool can be read (the connection is not opened: see CacheStorageInterface::isAvailable()).
   *
   * @param string $pool RENDER or RESULT
   *
   * @return bool
   *
   * @throws \InvalidArgumentException for another pool
   */
  public function isAvailable(string $pool): bool
  {
    $storage = $this->storage($pool);
    if (null === $storage)
    {
      return false;
    }
    try
    {
      return $storage->isAvailable();
    }
    catch (\Throwable $exception)
    {
      $this->error($pool, $exception);

      return false;
    }
  }

  /**
   * inspect
   * The entries of the pool whose key starts with one of the prefixes (every entry without prefix).
   *
   * @param string       $pool     RENDER or RESULT
   * @param list<string> $prefixes The beginnings of the keys
   * @param int          $limit    The entries listed (the first ones by key), 0 to count them only
   *
   * @return CacheContents|null null when the pool is not available or cannot be read
   *
   * @throws \InvalidArgumentException for another pool
   */
  public function inspect(string $pool, array $prefixes = [], int $limit = 0): ?CacheContents
  {
    $storage = $this->storage($pool);
    if (null === $storage)
    {
      return null;
    }
    try
    {
      return $storage->isAvailable() ? $this->read($storage, $prefixes, max(0, $limit)) : null;
    }
    catch (\Throwable $exception)
    {
      $this->error($pool, $exception);

      return null;
    }
  }

  /**
   * storage
   *
   * @param string $pool
   *
   * @return CacheStorageInterface|null
   *
   * @throws \InvalidArgumentException for another pool
   */
  private function storage(string $pool): ?CacheStorageInterface
  {
    return match ($pool)
    {
      self::RENDER => $this->render,
      self::RESULT => $this->result,
      default => throw new \InvalidArgumentException(\sprintf('The pool "%s" is not a pool of cache-bundle: "%s" or "%s".', $pool, self::RENDER, self::RESULT)),
    };
  }

  /**
   * read
   * The keys, then the values of the entries (their metadata), then the current versions of their tags.
   *
   * @param CacheStorageInterface $storage
   * @param list<string>          $prefixes
   * @param int                   $limit
   *
   * @return CacheContents
   */
  private function read(CacheStorageInterface $storage, array $prefixes, int $limit): CacheContents
  {
    $locators = [];
    $tagLocators = [];
    foreach ($storage->keys() as $key => $locator)
    {
      $key = (string) $key;
      if (str_ends_with($key, TagAwareAdapter::TAGS_PREFIX))
      {
        $tagLocators[substr($key, 0, -\strlen(TagAwareAdapter::TAGS_PREFIX))] = $locator;
      }
      elseif (!str_starts_with($key, self::LEGACY_TAGS_PREFIX) && $this->matches($key, $prefixes))
      {
        $locators[$key] = $locator;
      }
    }
    ksort($locators, \SORT_STRING);

    $now = time();
    $read = [];
    $tags = [];
    foreach (array_chunk($locators, self::BATCH, true) as $chunk)
    {
      foreach ($storage->fetch($chunk) as $key => $stored)
      {
        [$itemTags, $expiresAt] = $this->metadata($stored['value']);
        $expiresAt ??= $stored['expiresAt'];
        if (null !== $expiresAt && $now >= $expiresAt)
        {
          continue;
        }
        $read[(string) $key] = ['size' => \strlen($stored['value']), 'expiresAt' => $expiresAt, 'tags' => $itemTags];
        $tags += $itemTags;
      }
    }

    // The entries of the tags have their own key: "<tag>" followed by TagAwareAdapter::TAGS_PREFIX
    $versions = [];
    $tagKeys = [];
    foreach (array_keys($tags) as $tag)
    {
      if (isset($tagLocators[$tag]))
      {
        $tagKeys[$tag.TagAwareAdapter::TAGS_PREFIX] = $tagLocators[$tag];
      }
    }
    foreach (array_chunk($tagKeys, self::BATCH, true) as $chunk)
    {
      foreach ($storage->fetch($chunk) as $key => $stored)
      {
        $versions[substr((string) $key, 0, -\strlen(TagAwareAdapter::TAGS_PREFIX))] = $this->version($stored['value']);
      }
    }

    $count = 0;
    $staleCount = 0;
    $groups = [];
    $entries = [];
    foreach ($read as $key => $entry)
    {
      $stale = false;
      foreach ($entry['tags'] as $tag => $version)
      {
        if (($versions[$tag] ?? null) !== $version)
        {
          $stale = true;
          break;
        }
      }
      $group = CacheEntry::group($key);
      $groups[$group] ??= ['count' => 0, 'stale' => 0];
      if ($stale)
      {
        ++$staleCount;
        ++$groups[$group]['stale'];
      }
      else
      {
        ++$count;
        ++$groups[$group]['count'];
      }
      if (\count($entries) < $limit)
      {
        $entries[] = new CacheEntry($key, $entry['size'], $entry['expiresAt'], $stale);
      }
    }
    ksort($groups, \SORT_STRING);

    return new CacheContents($count, $staleCount, $groups, $entries);
  }

  /**
   * matches
   *
   * @param string       $key
   * @param list<string> $prefixes
   *
   * @return bool
   */
  private function matches(string $key, array $prefixes): bool
  {
    if ([] === $prefixes)
    {
      return true;
    }
    foreach ($prefixes as $prefix)
    {
      if (str_starts_with($key, $prefix))
      {
        return true;
      }
    }

    return false;
  }

  /**
   * metadata
   * The versions of the tags and the expiration of a stored value, written by serialize() with its metadata (the
   * values saved by get() or with tags); none for another value.
   *
   * @param string $value
   *
   * @return array{0: array<string, string>, 1: int|null} the versions by tag, the timestamp of the expiration
   */
  private function metadata(string $value): array
  {
    if (!str_starts_with($value, 'O:1:"'.self::VALUE_WRAPPER.'"'))
    {
      return [[], null];
    }
    $wrapper = @unserialize($value, ['allowed_classes' => [self::VALUE_WRAPPER]]);
    if (!\is_object($wrapper) || self::VALUE_WRAPPER !== $wrapper::class)
    {
      return [[], null];
    }
    $metadata = get_object_vars($wrapper)['metadata'] ?? [];
    $tags = [];
    foreach (\is_array($metadata['tags'] ?? null) ? $metadata['tags'] : [] as $tag => $version)
    {
      $tags[(string) $tag] = \is_scalar($version) ? (string) $version : '';
    }
    $expiry = $metadata['expiry'] ?? null;

    return [$tags, is_numeric($expiry) && $expiry > 0 ? (int) $expiry : null];
  }

  /**
   * version
   * The current version of a tag (a string written by serialize()), null when it cannot be read.
   *
   * @param string $value
   *
   * @return string|null
   */
  private function version(string $value): ?string
  {
    if (!str_starts_with($value, 's:'))
    {
      return null;
    }
    $version = @unserialize($value, ['allowed_classes' => false]);

    return \is_string($version) ? $version : null;
  }

  /**
   * error
   *
   * @param string     $pool
   * @param \Throwable $exception
   *
   * @return void
   */
  private function error(string $pool, \Throwable $exception): void
  {
    $this->logger?->error('The storage of the cache "{pool}" could not be read: {message}', [
      'pool' => $pool,
      'message' => $exception->getMessage(),
      'exception' => $exception,
    ]);
  }
}
