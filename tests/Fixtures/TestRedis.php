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

namespace Austral\CacheBundle\Tests\Fixtures;

/**
 * A phpredis connection in memory, for RedisStorage: SCAN (a page of COUNT keys matching the pattern, as the glob
 * patterns of Redis) and MGET only. The calls are recorded.
 */
final class TestRedis extends \Redis
{
  /**
   * @var list<string>
   */
  public array $calls = [];

  /**
   * @param array<string, string> $data The values by key of the server
   */
  public function __construct(public array $data = [])
  {
  }

  /**
   * scan
   *
   * @param mixed       $iterator The cursor, null or 0 at the start, 0 at the end
   * @param string|null $pattern
   * @param int         $count
   * @param string|null $type
   *
   * @param-out int $iterator
   *
   * @return list<string>
   */
  public function scan(&$iterator, ?string $pattern = null, int $count = 0, ?string $type = null): array
  {
    $this->calls[] = 'SCAN '.$pattern.' '.$count;
    $keys = array_keys($this->data);
    sort($keys);
    $offset = (int) $iterator;
    $page = \array_slice($keys, $offset, max(1, $count));
    $iterator = $offset + \count($page) < \count($keys) ? $offset + \count($page) : 0;

    return array_values(array_filter($page, static fn (string $key): bool => null === $pattern || fnmatch($pattern, $key)));
  }

  /**
   * mget
   *
   * @param list<string> $keys
   *
   * @return list<string|false>
   */
  public function mget(array $keys): array
  {
    $this->calls[] = 'MGET '.\count($keys);

    return array_map(fn (string $key): string|false => $this->data[$key] ?? false, $keys);
  }
}
