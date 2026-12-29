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

use Austral\CacheBundle\Cache\CacheTag;

/**
 * Austral Cache Entry.
 *
 * An entry of a pool, read by CacheInspector: its key, its group (the name of a render: "austral.render.<name>.<id>"
 * followed by the fingerprint of its context, RenderCache::key(); the first part of another key: "austral_domain" for
 * "austral_domain.enabled_domains"), its id in the group, the size of its stored value, its expiration and whether it
 * is stale (invalidated by one of its tags, still in the storage until it is read again or the pool is pruned).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class CacheEntry
{
  /**
   * CacheEntry constructor
   *
   * @param string   $key       The key of the entry in the pool
   * @param int      $size      Size of the stored value, in bytes
   * @param int|null $expiresAt Timestamp of its expiration, null when it does not expire (or it is not known)
   * @param bool     $stale     Invalidated by one of its tags
   */
  public function __construct(
    private string $key,
    private int $size,
    private ?int $expiresAt = null,
    private bool $stale = false,
  ) {
  }

  /**
   * group
   * The group of a key: the name of a render, the first part of another key.
   *
   * @param string $key
   *
   * @return string
   */
  public static function group(string $key): string
  {
    return explode('.', self::local($key), 2)[0];
  }

  /**
   * local
   * A key without the prefix of the renders ("austral.render.").
   *
   * @param string $key
   *
   * @return string
   */
  public static function local(string $key): string
  {
    return str_starts_with($key, CacheTag::RENDER_PREFIX) ? substr($key, \strlen(CacheTag::RENDER_PREFIX)) : $key;
  }

  /**
   * getKey
   *
   * @return string
   */
  public function getKey(): string
  {
    return $this->key;
  }

  /**
   * getGroup
   *
   * @return string
   */
  public function getGroup(): string
  {
    return self::group($this->key);
  }

  /**
   * getId
   * The key without its group (the id of a render followed by the fingerprint of its context), empty for a key
   * without dot.
   *
   * @return string
   */
  public function getId(): string
  {
    return explode('.', self::local($this->key), 2)[1] ?? '';
  }

  /**
   * getSize
   *
   * @return int
   */
  public function getSize(): int
  {
    return $this->size;
  }

  /**
   * getExpiresAt
   *
   * @return int|null
   */
  public function getExpiresAt(): ?int
  {
    return $this->expiresAt;
  }

  /**
   * isStale
   *
   * @return bool
   */
  public function isStale(): bool
  {
    return $this->stale;
  }
}
