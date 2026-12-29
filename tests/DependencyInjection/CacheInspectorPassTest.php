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

namespace Austral\CacheBundle\Tests\DependencyInjection;

use Austral\CacheBundle\AustralCacheBundle;
use Austral\CacheBundle\Cache\RenderCache;
use Austral\CacheBundle\Cache\ResultCache;
use Austral\CacheBundle\DependencyInjection\AustralCacheExtension;
use Austral\CacheBundle\DependencyInjection\Compiler\CacheInspectorPass;
use Austral\CacheBundle\Inspector\CacheInspector;
use Austral\CacheBundle\Inspector\FilesystemStorage;
use Austral\CacheBundle\Inspector\RedisStorage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Cache\DependencyInjection\CachePoolPass;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The storages of CacheInspector, from the pools as FrameworkBundle declares them (its adapters of cache.php, the
 * pools of AustralCacheExtension::prepend() registered as FrameworkExtension does, the CachePoolPass of symfony/cache):
 * the inspector reads the files that the pools of the container write.
 */
#[CoversClass(CacheInspectorPass::class)]
final class CacheInspectorPassTest extends TestCase
{
  private string $directory;

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->directory = sys_get_temp_dir().'/austral-cache-pass-'.bin2hex(random_bytes(4));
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
   * testTheInspectorReadsTheFilesystemPoolsOfTheContainer
   *
   * @return void
   */
  public function testTheInspectorReadsTheFilesystemPoolsOfTheContainer(): void
  {
    $container = $this->container('cache.adapter.filesystem');
    $container->compile();

    $renderCache = $container->get(RenderCache::class);
    self::assertInstanceOf(RenderCache::class, $renderCache);
    $renderCache->get('component', 1, static fn (): string => '<p>1</p>');
    $renderCache->get('component', 2, static fn (): string => '<p>2</p>');
    $resultPool = $container->get(AustralCacheExtension::RESULT_POOL);
    self::assertInstanceOf(CacheItemPoolInterface::class, $resultPool);
    $resultPool->save($resultPool->getItem('austral_domain.enabled_domains')->set([]));

    $inspector = $container->get(CacheInspector::class);
    self::assertInstanceOf(CacheInspector::class, $inspector);
    self::assertSame(2, $inspector->inspect(CacheInspector::RENDER)?->getCount(), 'The namespace and the directory of the pool of the renders, under its TagAwareAdapter.');
    self::assertSame(1, $inspector->inspect(CacheInspector::RESULT)?->getCount());
  }

  /**
   * testARedisPoolIsReadOnItsConnection
   *
   * @return void
   */
  public function testARedisPoolIsReadOnItsConnection(): void
  {
    $container = $this->container('cache.adapter.redis', 'redis://localhost');
    new CachePoolPass()->process($container);
    new CacheInspectorPass()->process($container);

    $storage = $container->getDefinition(CacheInspector::class)->getArgument('$render');
    self::assertInstanceOf(Definition::class, $storage);
    self::assertSame(RedisStorage::class, $storage->getClass());
    $connection = $storage->getArgument('$connection');
    self::assertInstanceOf(ServiceClosureArgument::class, $connection, 'The connection is opened at the first read only.');
    $pool = $container->getDefinition(CacheInspectorPass::RENDER_INNER_POOL);
    self::assertEquals($pool->getArgument(0), $connection->getValues()[0]);
    self::assertSame($pool->getArgument(1), $storage->getArgument('$namespace'));
    self::assertNotSame($storage->getArgument('$namespace'), $container->getDefinition(CacheInspector::class)->getArgument('$result')?->getArgument('$namespace'), 'One namespace by pool.');
  }

  /**
   * testNoStorageWithThePoolOfTheApplicationOrADisabledCache
   *
   * @return void
   */
  public function testNoStorageWithThePoolOfTheApplicationOrADisabledCache(): void
  {
    foreach ([['enabled' => false], ['adapter' => 'pool', 'pool' => 'cache.app']] as $config)
    {
      $container = $this->container('cache.adapter.filesystem', null, $config);
      new CachePoolPass()->process($container);
      new CacheInspectorPass()->process($container);

      self::assertNull($container->getDefinition(CacheInspector::class)->getArgument('$render'));
      self::assertNull($container->getDefinition(CacheInspector::class)->getArgument('$result'));
    }
  }

  /**
   * testAFilesystemPoolGivesItsDirectoryAndNamespace
   *
   * @return void
   */
  public function testAFilesystemPoolGivesItsDirectoryAndNamespace(): void
  {
    $container = $this->container('cache.adapter.filesystem');
    new CachePoolPass()->process($container);
    new CacheInspectorPass()->process($container);

    $storage = $container->getDefinition(CacheInspector::class)->getArgument('$result');
    self::assertInstanceOf(Definition::class, $storage);
    self::assertSame(FilesystemStorage::class, $storage->getClass());
    self::assertSame('%kernel.cache_dir%/pools/app', $storage->getArgument('$directory'));
    self::assertSame($container->getDefinition(AustralCacheExtension::RESULT_POOL)->getArgument(0), $storage->getArgument('$namespace'));
  }

  /**
   * container
   * The adapters of FrameworkBundle, the two pools of cache-bundle declared with an adapter as FrameworkExtension does,
   * cache-bundle loaded.
   *
   * @param string               $adapter
   * @param string|null          $provider
   * @param array<string, mixed> $config   Configuration of cache-bundle
   *
   * @return ContainerBuilder
   */
  private function container(string $adapter, ?string $provider = null, array $config = []): ContainerBuilder
  {
    $container = new ContainerBuilder();
    $container->setParameter('kernel.project_dir', $this->directory);
    $container->setParameter('kernel.container_class', 'AustralCacheTestContainer');
    $container->setParameter('kernel.cache_dir', $this->directory);
    $container->setParameter('kernel.debug', false);
    new PhpFileLoader($container, new FileLocator(\dirname((string) new \ReflectionClass(FrameworkBundle::class)->getFileName()).'/Resources/config'))->load('cache.php');
    $container->addCompilerPass(new CachePoolPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 32);
    $container->setDefinition('event_dispatcher', new Definition(EventDispatcher::class));
    $container->setDefinition('request_stack', new Definition(RequestStack::class));

    $tag = ['default_lifetime' => 0] + (null !== $provider ? ['provider' => $provider] : []);
    $container->setDefinition(AustralCacheExtension::RESULT_POOL, new ChildDefinition($adapter))->setPublic(true)->addTag('cache.pool', $tag);
    $container->setDefinition(CacheInspectorPass::RENDER_INNER_POOL, new ChildDefinition($adapter))->addTag('cache.pool', $tag + ['name' => AustralCacheExtension::RENDER_POOL]);
    $container->register(AustralCacheExtension::RENDER_POOL, TagAwareAdapter::class)
      ->setArguments([new Reference(CacheInspectorPass::RENDER_INNER_POOL), null])
      ->setPublic(true);

    new AustralCacheBundle()->build($container);
    new AustralCacheExtension()->load([$config], $container);
    foreach ([RenderCache::class, ResultCache::class, CacheInspector::class] as $id)
    {
      $container->getDefinition($id)->setPublic(true);
    }

    return $container;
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
