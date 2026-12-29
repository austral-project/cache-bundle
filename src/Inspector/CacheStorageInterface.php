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
 * Austral Cache Storage Interface.
 *
 * The storage of a pool of cache-bundle, read by CacheInspector: the keys of the pool, then the stored values of some
 * of them. The keys are those given to the pool (without its namespace), the values as the adapter wrote them (the
 * serialised value, wrapped with its metadata by the cache items). Nothing is read before a call.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface CacheStorageInterface
{
  /**
   * isAvailable
   * The storage can be read (e.g. the client of the connection is supported).
   *
   * @return bool
   */
  public function isAvailable(): bool;

  /**
   * keys
   * The keys of the pool, each with what fetch() needs to read it (a file, a key of the server). An entry known to be
   * expired without reading its value is left out.
   *
   * @return iterable<string, string> key => locator
   */
  public function keys(): iterable;

  /**
   * fetch
   * The stored values of the entries, the expired or removed ones left out.
   *
   * @param array<string, string> $locators key => locator, as given by keys()
   *
   * @return array<string, array{value: string, expiresAt: int|null}> by key; expiresAt: a timestamp, null when the
   *                                                                  entry does not expire or the storage does not
   *                                                                  tell
   */
  public function fetch(array $locators): array;
}
