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
use Austral\CacheBundle\Inspector\CacheContents;
use Austral\CacheBundle\Inspector\CacheEntry;
use Austral\CacheBundle\Inspector\CacheInspector;
use Austral\CacheBundle\Inspector\CacheStorageInterface;
use Austral\CacheBundle\Inspector\FilesystemStorage;
use Austral\CacheBundle\Tests\Fixtures\TestLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

/**
 * The entries of the pools read in the files of real filesystem pools (a temporary directory), as the adapters of
 * FrameworkBundle write them: the renders under a TagAwareAdapter (their tags apart, stale once a tag is
 * invalidated), the results in a plain pool.
 */
#[CoversClass(CacheInspector::class)]
#[CoversClass(FilesystemStorage::class)]
#[CoversClass(CacheContents::class)]
#[CoversClass(CacheEntry::class)]
final class CacheInspectorTest extends TestCase
{
  private const string RENDER_NAMESPACE = 'X7hd-Q+2_a';
  private const string RESULT_NAMESPACE = 'P0q.Lm9z1b';

  private string $directory;

  private FilesystemAdapter $renderPool;

  private RenderCache $renderCache;

  private FilesystemAdapter $resultPool;

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->directory = sys_get_temp_dir().'/austral-cache-inspector-'.bin2hex(random_bytes(4));
    $this->renderPool = new FilesystemAdapter(self::RENDER_NAMESPACE, 0, $this->directory);
    $this->renderCache = new RenderCache(new TagAwareAdapter($this->renderPool), 0);
    $this->resultPool = new FilesystemAdapter(self::RESULT_NAMESPACE, 0, $this->directory);
  }

  /**
   * tearDown
   *
   * @return void
   */
  protected function tearDown(): void
  {
    $this->remove($this->directory);
  }

  /**
   * testTheRendersAreCountedByTypeWithoutTheirTags
   *
   * @return void
   */
  public function testTheRendersAreCountedByTypeWithoutTheirTags(): void
  {
    $this->render('component', 1);
    $this->render('component', 2);
    $this->render('menu', 'main');

    $contents = $this->inspector()->inspect(CacheInspector::RENDER, [], 10);

    self::assertNotNull($contents);
    self::assertSame(3, $contents->getCount(), 'The entries of the tags are not counted.');
    self::assertSame(0, $contents->getStale());
    self::assertSame(['component' => ['count' => 2, 'stale' => 0], 'menu' => ['count' => 1, 'stale' => 0]], $contents->getGroups());
    self::assertFalse($contents->isTruncated());
    $entries = $contents->getEntries();
    self::assertSame([CacheTag::forRender('component', 1), CacheTag::forRender('component', 2), CacheTag::forRender('menu', 'main')], array_map(static fn (CacheEntry $entry): string => $entry->getKey(), $entries), 'By key.');
    self::assertSame('component', $entries[0]->getGroup());
    self::assertSame('1', $entries[0]->getId());
    self::assertGreaterThan(\strlen('<p>component 1</p>'), $entries[0]->getSize(), 'The size of the stored value.');
    self::assertNull($entries[0]->getExpiresAt());
    self::assertFalse($entries[0]->isStale());
  }

  /**
   * testThePrefixesFilterTheEntries
   *
   * @return void
   */
  public function testThePrefixesFilterTheEntries(): void
  {
    $this->render('component', 1);
    $this->render('component', 2);
    $this->render('components', 3);
    $this->render('menu', 'main');

    $contents = $this->inspector()->inspect(CacheInspector::RENDER, [CacheTag::forRender('component').'.'], 10);

    self::assertNotNull($contents);
    self::assertSame(2, $contents->getCount(), 'The keys of "components" do not start with the prefix of "component".');
    self::assertSame(['component'], array_keys($contents->getGroups()));
    self::assertSame(3, $this->inspector()->inspect(CacheInspector::RENDER, [CacheTag::forRender('component').'.', CacheTag::forRender('menu').'.'])?->getCount(), 'Several prefixes.');
  }

  /**
   * testTheLimitOnlyLimitsTheList
   *
   * @return void
   */
  public function testTheLimitOnlyLimitsTheList(): void
  {
    $this->render('component', 1);
    $this->render('component', 2);
    $this->render('menu', 'main');

    $contents = $this->inspector()->inspect(CacheInspector::RENDER, [], 1);

    self::assertNotNull($contents);
    self::assertSame(3, $contents->getCount());
    self::assertCount(1, $contents->getEntries());
    self::assertTrue($contents->isTruncated());
    self::assertSame([], $this->inspector()->inspect(CacheInspector::RENDER)?->getEntries(), 'Without limit: counted only.');
  }

  /**
   * testAnInvalidatedEntryIsStaleUntilItIsRenderedAgain
   *
   * @return void
   */
  public function testAnInvalidatedEntryIsStaleUntilItIsRenderedAgain(): void
  {
    $this->render('component', 1);
    $this->render('component', 2);
    $this->render('menu', 'main');

    $this->renderCache->invalidate('component', 1);
    $contents = $this->inspector()->inspect(CacheInspector::RENDER, [], 10);

    self::assertNotNull($contents);
    self::assertSame(2, $contents->getCount(), 'Still in the storage, not counted.');
    self::assertSame(1, $contents->getStale());
    self::assertSame(['count' => 1, 'stale' => 1], $contents->getGroups()['component']);
    self::assertTrue($contents->getEntries()[0]->isStale());
    self::assertFalse($contents->getEntries()[1]->isStale());

    $this->renderCache->invalidate('menu');
    self::assertSame(['component' => ['count' => 1, 'stale' => 1], 'menu' => ['count' => 0, 'stale' => 1]], $this->inspector()->inspect(CacheInspector::RENDER)?->getGroups(), 'A type invalidated.');

    $this->render('component', 1);
    self::assertSame(2, $this->inspector()->inspect(CacheInspector::RENDER)?->getCount(), 'Rendered again: saved with the new version of its tags.');
  }

  /**
   * testAnExpiredEntryIsLeftOut
   *
   * @return void
   */
  public function testAnExpiredEntryIsLeftOut(): void
  {
    $this->renderCache->get('component', 1, static fn (): string => '<p>1</p>', [], [], 60);
    $this->render('component', 2);

    $entries = $this->inspector()->inspect(CacheInspector::RENDER, [], 10)?->getEntries() ?? [];
    self::assertCount(2, $entries);
    self::assertEqualsWithDelta(time() + 60, $entries[0]->getExpiresAt(), 2, 'The expiration of a render with a lifetime.');

    $this->expireFile(CacheTag::forRender('component', 1));
    self::assertSame(1, $this->inspector()->inspect(CacheInspector::RENDER)?->getCount());
  }

  /**
   * testTheResultsAreReadInTheirPool
   *
   * @return void
   */
  public function testTheResultsAreReadInTheirPool(): void
  {
    foreach (['austral_domain.enabled_domains' => [['id' => 1]], 'app.menus' => [['id' => 2]], 'app.pages' => []] as $key => $rows)
    {
      $this->resultPool->save($this->resultPool->getItem($key)->set($rows));
    }
    $this->render('component', 1);

    $contents = $this->inspector()->inspect(CacheInspector::RESULT, [], 10);

    self::assertNotNull($contents);
    self::assertSame(3, $contents->getCount(), 'The renders are in another pool.');
    self::assertSame(['app' => ['count' => 2, 'stale' => 0], 'austral_domain' => ['count' => 1, 'stale' => 0]], $contents->getGroups());
    self::assertSame('enabled_domains', $contents->getEntries()[2]->getId());
    self::assertSame(1, $this->inspector()->inspect(CacheInspector::RENDER)?->getCount());
  }

  /**
   * testAPoolWithoutStorageIsNotAvailable
   *
   * @return void
   */
  public function testAPoolWithoutStorageIsNotAvailable(): void
  {
    $inspector = new CacheInspector();

    self::assertFalse($inspector->isAvailable(CacheInspector::RENDER));
    self::assertNull($inspector->inspect(CacheInspector::RENDER));
    self::assertNull($inspector->inspect(CacheInspector::RESULT));
    self::assertTrue($this->inspector()->isAvailable(CacheInspector::RESULT));
    self::assertSame(0, $this->inspector()->inspect(CacheInspector::RESULT)?->getCount(), 'An empty pool, its directory not created yet.');
  }

  /**
   * testAnotherPoolIsRefused
   *
   * @return void
   */
  public function testAnotherPoolIsRefused(): void
  {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('The pool "app" is not a pool of cache-bundle');

    $this->inspector()->inspect('app');
  }

  /**
   * testAStorageThatCannotBeReadIsLogged
   *
   * @return void
   */
  public function testAStorageThatCannotBeReadIsLogged(): void
  {
    $storage = $this->createStub(CacheStorageInterface::class);
    $storage->method('isAvailable')->willReturn(true);
    $storage->method('keys')->willThrowException(new \RuntimeException('Connection refused'));
    $logger = new TestLogger();

    self::assertNull(new CacheInspector($storage, null, $logger)->inspect(CacheInspector::RENDER));
    self::assertCount(1, $logger->records);
    self::assertSame('error', $logger->records[0]['level']);
    self::assertSame('Connection refused', $logger->records[0]['context']['message'] ?? null);
  }

  /**
   * inspector
   *
   * @return CacheInspector
   */
  private function inspector(): CacheInspector
  {
    return new CacheInspector(new FilesystemStorage($this->directory, self::RENDER_NAMESPACE), new FilesystemStorage($this->directory, self::RESULT_NAMESPACE));
  }

  /**
   * render
   *
   * @param string     $name
   * @param string|int $id
   *
   * @return void
   */
  private function render(string $name, string|int $id): void
  {
    $this->renderCache->get($name, $id, static fn (): string => "<p>{$name} {$id}</p>");
  }

  /**
   * expireFile
   * The file of an entry of the pool of the renders gets an expiration in the past.
   *
   * @param string $key
   *
   * @return void
   */
  private function expireFile(string $key): void
  {
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->directory.'/'.self::RENDER_NAMESPACE, \FilesystemIterator::SKIP_DOTS)) as $file)
    {
      $parts = explode("\n", (string) file_get_contents((string) $file), 3);
      if (3 === \count($parts) && rawurldecode($parts[1]) === $key)
      {
        file_put_contents((string) $file, (time() - 10)."\n".$parts[1]."\n".$parts[2]);

        return;
      }
    }
    self::fail("No file for {$key}.");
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
