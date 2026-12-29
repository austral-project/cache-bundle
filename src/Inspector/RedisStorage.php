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
 * Austral Redis Storage.
 *
 * The keys of a pool of the adapter "redis" (RedisAdapter of symfony/cache) on a phpredis connection (\Redis): the
 * keys of the server that start with the namespace of the pool and ":", read by SCAN (never KEYS: the server is not
 * blocked), by batches, then their values by MGET. The server removes the expired entries itself; the expiration of
 * an entry is the one of its metadata (CacheInspector), the TTL of the server is not read. The connection is created
 * at the first read only. Another client (Predis, a cluster, RedisArray) cannot be read: keys() and fetch() give
 * nothing, and isAvailable() is false.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class RedisStorage implements CacheStorageInterface
{
  /**
   * RedisStorage constructor
   *
   * @param \Closure(): object $connection The connection of the pool (the provider of the adapter)
   * @param string             $namespace  Namespace of the pool (set by the CachePoolPass of symfony/cache)
   * @param int                $batch      Keys asked by SCAN at a time (COUNT), and read by MGET at a time
   */
  public function __construct(
    private readonly \Closure $connection,
    private readonly string $namespace,
    private readonly int $batch = 1000,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function isAvailable(): bool
  {
    return null !== $this->redis();
  }

  /**
   * {@inheritDoc}
   */
  public function keys(): iterable
  {
    $redis = $this->redis();
    if (null === $redis)
    {
      return;
    }
    $prefix = $this->prefix();
    // The characters of a pattern of Redis are escaped: the namespace is matched as it is
    $pattern = addcslashes($prefix, '*?[]^-\\').'*';
    $iterator = null;
    do
    {
      $keys = $redis->scan($iterator, $pattern, $this->batch);
      foreach (\is_array($keys) ? $keys : [] as $id)
      {
        if (str_starts_with($id, $prefix))
        {
          yield substr($id, \strlen($prefix)) => $id;
        }
      }
    }
    while (0 !== (int) $iterator);
  }

  /**
   * {@inheritDoc}
   */
  public function fetch(array $locators): array
  {
    $redis = $this->redis();
    if (null === $redis || [] === $locators)
    {
      return [];
    }
    $values = [];
    foreach (array_chunk($locators, max(1, $this->batch), true) as $chunk)
    {
      $read = $redis->mget(array_values($chunk));
      if (!\is_array($read))
      {
        continue;
      }
      // MGET answers in the order of the keys, false for a key that does not exist
      $read = array_values($read);
      foreach (array_keys($chunk) as $index => $key)
      {
        $value = $read[$index] ?? false;
        if (\is_string($value))
        {
          $values[(string) $key] = ['value' => $value, 'expiresAt' => null];
        }
      }
    }

    return $values;
  }

  /**
   * redis
   * The connection, when it is a phpredis connection.
   *
   * @return \Redis|null
   */
  private function redis(): ?\Redis
  {
    $redis = ($this->connection)();

    return $redis instanceof \Redis ? $redis : null;
  }

  /**
   * prefix
   * The beginning of the ids of the entries of the pool on the server.
   *
   * @return string
   */
  private function prefix(): string
  {
    return '' !== $this->namespace ? $this->namespace.':' : '';
  }
}
