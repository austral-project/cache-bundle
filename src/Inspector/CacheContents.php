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

/**
 * Austral Cache Contents.
 *
 * What CacheInspector read in a pool: the number of entries (the stale ones apart), by group too, and the first
 * entries by key (up to the limit asked).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class CacheContents
{
  /**
   * CacheContents constructor
   *
   * @param int                                          $count   Entries that are not stale
   * @param int                                          $stale   Entries invalidated by a tag, still in the storage
   * @param array<string, array{count: int, stale: int}> $groups  By group (CacheEntry::group()), sorted by name
   * @param list<CacheEntry>                             $entries The first entries by key, up to the limit asked
   */
  public function __construct(
    private int $count,
    private int $stale,
    private array $groups,
    private array $entries,
  ) {
  }

  /**
   * getCount
   * The entries that are not stale.
   *
   * @return int
   */
  public function getCount(): int
  {
    return $this->count;
  }

  /**
   * getStale
   * The entries invalidated by a tag, still in the storage.
   *
   * @return int
   */
  public function getStale(): int
  {
    return $this->stale;
  }

  /**
   * getGroups
   *
   * @return array<string, array{count: int, stale: int}>
   */
  public function getGroups(): array
  {
    return $this->groups;
  }

  /**
   * getEntries
   *
   * @return list<CacheEntry>
   */
  public function getEntries(): array
  {
    return $this->entries;
  }

  /**
   * isTruncated
   * Some entries are not in getEntries() (the limit).
   *
   * @return bool
   */
  public function isTruncated(): bool
  {
    return \count($this->entries) < $this->count + $this->stale;
  }
}
