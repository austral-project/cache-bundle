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

namespace Austral\CacheBundle\DependencyInjection\Compiler;

use Austral\CacheBundle\DependencyInjection\AustralCacheExtension;
use Austral\CacheBundle\DependencyInjection\Configuration;
use Austral\CacheBundle\Inspector\CacheInspector;
use Austral\CacheBundle\Inspector\FilesystemStorage;
use Austral\CacheBundle\Inspector\RedisStorage;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Austral Cache Inspector Pass.
 *
 * Gives CacheInspector the storages of the two pools declared in FrameworkBundle (AustralCacheExtension::prepend()),
 * once the CachePoolPass of symfony/cache has set their namespaces (it runs before: priority 32): the directory and
 * the namespace of a pool of the adapter "filesystem" (FilesystemStorage), the connection and the namespace of a pool
 * of the adapter "redis" (RedisStorage). The pool of the renders is read below its TagAwareAdapter
 * (".austral_cache.render.inner"). Nothing for a disabled cache, the adapter "pool" or without FrameworkBundle: the
 * storages stay null.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class CacheInspectorPass implements CompilerPassInterface
{
  /**
   * Service of the pool of the renders under its TagAwareAdapter (FrameworkBundle, option "tags").
   */
  public const string RENDER_INNER_POOL = '.'.AustralCacheExtension::RENDER_POOL.'.inner';

  /**
   * {@inheritDoc}
   */
  public function process(ContainerBuilder $container): void
  {
    if (!$container->hasDefinition(CacheInspector::class) || !$container->hasParameter('austral_cache'))
    {
      return;
    }
    $config = $container->getParameter('austral_cache');
    if (!\is_array($config) || !($config['enabled'] ?? false) || Configuration::ADAPTER_POOL === ($config['adapter'] ?? null))
    {
      return;
    }
    $container->getDefinition(CacheInspector::class)
      ->setArgument('$render', $this->storage($container, self::RENDER_INNER_POOL))
      ->setArgument('$result', $this->storage($container, AustralCacheExtension::RESULT_POOL));
  }

  /**
   * storage
   * The definition of the storage of a pool, from its arguments and those of its parents (an adapter of
   * FrameworkBundle: cache.adapter.filesystem, cache.adapter.redis).
   *
   * @param ContainerBuilder $container
   * @param string           $id        Service of the pool
   *
   * @return Definition|null null for another adapter
   */
  private function storage(ContainerBuilder $container, string $id): ?Definition
  {
    if (!$container->hasDefinition($id))
    {
      return null;
    }
    $definition = $container->getDefinition($id);
    $class = $definition->getClass();
    $arguments = [];
    while (true)
    {
      foreach ($definition->getArguments() as $index => $argument)
      {
        $index = \is_string($index) && str_starts_with($index, 'index_') ? (int) substr($index, 6) : $index;
        $arguments += [$index => $argument];
      }
      if (!$definition instanceof ChildDefinition || !$container->hasDefinition($definition->getParent()))
      {
        break;
      }
      $definition = $container->getDefinition($definition->getParent());
      $class ??= $definition->getClass();
    }
    $class = null !== $class ? $container->getParameterBag()->resolveValue($class) : null;
    if (!\is_string($class))
    {
      return null;
    }
    // FilesystemAdapter($namespace, $defaultLifetime, $directory, $marshaller)
    if (is_a($class, FilesystemAdapter::class, true) && \is_string($arguments[0] ?? null) && \is_string($arguments[2] ?? null))
    {
      return new Definition(FilesystemStorage::class, ['$directory' => $arguments[2], '$namespace' => $arguments[0]]);
    }
    // RedisAdapter($redis, $namespace, $defaultLifetime, $marshaller)
    if (is_a($class, RedisAdapter::class, true) && ($arguments[0] ?? null) instanceof Reference && \is_string($arguments[1] ?? null))
    {
      return new Definition(RedisStorage::class, ['$connection' => new ServiceClosureArgument($arguments[0]), '$namespace' => $arguments[1]]);
    }

    return null;
  }
}
