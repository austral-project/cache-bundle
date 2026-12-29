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

namespace Austral\CacheBundle\Tests\Bridge\Admin;

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\CacheBundle\Bridge\Admin\CacheAdmin;
use Austral\CacheBundle\Cache\RenderCache;
use Austral\CacheBundle\Inspector\CacheInspector;
use Austral\CacheBundle\Inspector\FilesystemStorage;
use Austral\CacheBundle\Tests\Fixtures\TestUrlGenerator;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The module "cache" as admin-bundle builds it (its role ROLE_CACHE), and two filesystem pools in a temporary
 * directory, for the tests of the bridge.
 */
trait AdminTestTrait
{
  private string $directory;

  private FilesystemAdapter $renderPool;

  private FilesystemAdapter $resultPool;

  /**
   * pools
   *
   * @return void
   */
  private function pools(): void
  {
    $this->directory = sys_get_temp_dir().'/austral-cache-admin-'.bin2hex(random_bytes(4));
    $this->renderPool = new FilesystemAdapter('render', 0, $this->directory);
    $this->resultPool = new FilesystemAdapter('result', 0, $this->directory);
  }

  /**
   * renderCache
   *
   * @return RenderCache
   */
  private function renderCache(): RenderCache
  {
    return new RenderCache(new TagAwareAdapter($this->renderPool), 0);
  }

  /**
   * inspector
   *
   * @return CacheInspector
   */
  private function inspector(): CacheInspector
  {
    return new CacheInspector(new FilesystemStorage($this->directory, 'render'), new FilesystemStorage($this->directory, 'result'));
  }

  /**
   * registry
   *
   * @param bool $enabled The module of the caches is enabled
   *
   * @return ModuleRegistry
   */
  private function registry(bool $enabled = true): ModuleRegistry
  {
    return new ModuleRegistry($enabled ? ['cache' => ['key' => 'cache', 'path' => 'cache', 'admin' => CacheAdmin::class, 'actions' => ['index' => 'index'], 'picto' => 'austral-picto/refresh']] : []);
  }

  /**
   * access
   *
   * @param list<string> $roles
   *
   * @return ModuleAccess
   */
  private function access(array $roles): ModuleAccess
  {
    $checker = $this->createStub(AuthorizationCheckerInterface::class);
    $checker->method('isGranted')->willReturnCallback(static fn (mixed $attribute): bool => \in_array($attribute, $roles, true));

    return new ModuleAccess($checker, $this->registry());
  }

  /**
   * module
   *
   * @return Module
   */
  private function module(): Module
  {
    return new Module($this->registry()->get('cache'), $this->access(['ROLE_CACHE']));
  }

  /**
   * urls
   *
   * @return AdminUrlGenerator
   */
  private function urls(): AdminUrlGenerator
  {
    return new AdminUrlGenerator(new TestUrlGenerator());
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
