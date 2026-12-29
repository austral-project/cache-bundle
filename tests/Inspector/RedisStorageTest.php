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

namespace Austral\CacheBundle\Tests\Inspector;

use Austral\CacheBundle\Cache\CacheTag;
use Austral\CacheBundle\Cache\RenderCache;
use Austral\CacheBundle\Inspector\CacheInspector;
use Austral\CacheBundle\Inspector\FilesystemStorage;
use Austral\CacheBundle\Inspector\RedisStorage;
use Austral\CacheBundle\Tests\Fixtures\TestRedis;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

/**
 * The keys of a pool on a Redis server, read with a double of the phpredis connection (TestRedis: no server in the
 * tests): SCAN on the namespace of the pool by batches, never KEYS, then MGET. The values are those written by real
 * adapters (a filesystem pool copied to the double), so that the inspector reads them as on a server.
 */
#[CoversClass(RedisStorage::class)]
#[RequiresPhpExtension('redis')]
final class RedisStorageTest extends TestCase
{
  private const string NAMESPACE = 'X7hd-Q+2_a';

  /**
   * testTheKeysOfTheNamespaceAreScannedByBatches
   *
   * @return void
   */
  public function testTheKeysOfTheNamespaceAreScannedByBatches(): void
  {
    $redis = new TestRedis([
      self::NAMESPACE.':austral.render.component.1' => 'a',
      self::NAMESPACE.':austral.render.component.2' => 'bb',
      'Other-name:austral.render.component.1' => 'c',
      'X7hd-Q+2_b:austral.render.component.3' => 'd',
    ]);
    $storage = new RedisStorage(static fn (): \Redis => $redis, self::NAMESPACE, 1);

    $keys = iterator_to_array($storage->keys());

    self::assertSame(['austral.render.component.1' => self::NAMESPACE.':austral.render.component.1', 'austral.render.component.2' => self::NAMESPACE.':austral.render.component.2'], $keys, 'The namespace removed; a pattern without its special characters.');
    self::assertCount(4, array_filter($redis->calls, static fn (string $call): bool => str_starts_with($call, 'SCAN ')), 'A batch of one key at a time, until the cursor is back to 0.');
    self::assertSame('SCAN X7hd\-Q+2_a:* 1', $redis->calls[0]);
    self::assertSame(['austral.render.component.2' => ['value' => 'bb', 'expiresAt' => null]], $storage->fetch(['austral.render.component.2' => self::NAMESPACE.':austral.render.component.2', 'gone' => self::NAMESPACE.':gone']));
  }

  /**
   * testTheInspectorReadsTheEntriesOfTheServer
   *
   * @return void
   */
  public function testTheInspectorReadsTheEntriesOfTheServer(): void
  {
    $directory = sys_get_temp_dir().'/austral-cache-redis-'.bin2hex(random_bytes(4));
    $renderCache = new RenderCache(new TagAwareAdapter(new FilesystemAdapter(self::NAMESPACE, 0, $directory)), 0);
    $renderCache->get('component', 1, static fn (): string => '<p>1</p>');
    $renderCache->get('component', 2, static fn (): string => '<p>2</p>');
    $renderCache->invalidate('component', 2);
    $files = new FilesystemStorage($directory, self::NAMESPACE);
    $data = [];
    foreach ($files->fetch(iterator_to_array($files->keys())) as $key => $stored)
    {
      $data[self::NAMESPACE.':'.$key] = $stored['value'];
    }
    $redis = new TestRedis($data);

    $contents = new CacheInspector(new RedisStorage(static fn (): \Redis => $redis, self::NAMESPACE))->inspect(CacheInspector::RENDER, [], 10);

    self::assertNotNull($contents);
    self::assertSame(1, $contents->getCount());
    self::assertSame(1, $contents->getStale());
    self::assertSame(CacheTag::forRender('component', 2), $contents->getEntries()[1]->getKey());
    self::assertTrue($contents->getEntries()[1]->isStale());
    self::assertSame([], array_filter($redis->calls, static fn (string $call): bool => str_starts_with($call, 'KEYS')), 'Never KEYS.');
    $this->remove($directory);
  }

  /**
   * testAnotherClientIsNotAvailable
   *
   * @return void
   */
  public function testAnotherClientIsNotAvailable(): void
  {
    $opened = new \ArrayObject();
    $storage = new RedisStorage(static function () use ($opened): object {
      $opened->append(true);

      return new \stdClass();
    }, self::NAMESPACE);

    self::assertCount(0, $opened, 'No connection before a read.');
    self::assertFalse($storage->isAvailable());
    self::assertSame([], iterator_to_array($storage->keys()));
    self::assertNull(new CacheInspector($storage)->inspect(CacheInspector::RENDER));
    self::assertGreaterThan(0, \count($opened));
  }

  /**
   * remove
   *
   * @param string $path
   *
   * @return void
   */
  private function remove(string $path): void
  {
    if (is_dir($path))
    {
      foreach (scandir($path) ?: [] as $name)
      {
        if ('.' !== $name && '..' !== $name)
        {
          $this->remove($path.'/'.$name);
        }
      }
      rmdir($path);
    }
    elseif (is_file($path))
    {
      unlink($path);
    }
  }
}
