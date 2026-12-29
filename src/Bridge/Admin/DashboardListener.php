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

namespace Austral\CacheBundle\Bridge\Admin;

use Austral\AdminBundle\Dashboard\Action;
use Austral\AdminBundle\Dashboard\Tile;
use Austral\AdminBundle\Event\DashboardEvent;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleDefinition;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\CacheBundle\Cache\ResultCache;
use Austral\CacheBundle\Inspector\CacheInspector;

/**
 * Austral Dashboard Listener.
 *
 * Values of the dashboard for the users who can open the page module "cache" (CacheAdmin, found by its Admin: the
 * application can change its route):
 * - the tile "cache": the entries of the renders and of the results (CacheInspector, "–" for a pool that cannot be
 *   read), a link to the module; no tile when no pool can be read;
 * - the action "cache_result": "Clear the cache of the results", a POST with the CSRF token of the admin to the module
 *   (CacheAdmin::CLEAR_RESULT), with a confirmation, when the cache of the results is enabled.
 * The pools are read only when the dashboard is shown.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DashboardListener
{
  /**
   * Key of the tile of the dashboard.
   */
  public const string TILE = 'cache';

  /**
   * Key of the action of the dashboard.
   */
  public const string ACTION = 'cache_result';

  /**
   * DashboardListener constructor
   *
   * @param ModuleRegistry    $modules
   * @param ModuleAccess      $moduleAccess
   * @param AdminUrlGenerator $urls
   * @param CacheInspector    $inspector
   * @param ResultCache       $resultCache
   */
  public function __construct(
    private readonly ModuleRegistry $modules,
    private readonly ModuleAccess $moduleAccess,
    private readonly AdminUrlGenerator $urls,
    private readonly CacheInspector $inspector,
    private readonly ResultCache $resultCache,
  ) {
  }

  /**
   * dashboard
   * Listener of austral.admin.dashboard.
   *
   * @param DashboardEvent $event
   *
   * @return void
   */
  public function dashboard(DashboardEvent $event): void
  {
    $definition = $this->module();
    if (null === $definition || !$this->moduleAccess->isGranted($definition, ModuleAction::LIST))
    {
      return;
    }
    $render = $this->inspector->inspect(CacheInspector::RENDER);
    $result = $this->inspector->inspect(CacheInspector::RESULT);
    if (null !== $render || null !== $result)
    {
      $value = \sprintf('%s · %s', $render?->getCount() ?? '–', $result?->getCount() ?? '–');
      $event->addTile(new Tile(self::TILE, 'dashboard.tiles.cache.entitled', $value, $this->urls->definition($definition), 'austral-picto/refresh', 2, [], 900));
    }
    if ($this->resultCache->isEnabled())
    {
      $event->addAction(new Action(
        self::ACTION,
        'dashboard.actions.cache_result.entitled',
        $this->urls->definition($definition, ModuleAction::LIST, [CacheAdmin::CLEAR => CacheAdmin::CLEAR_RESULT]),
        'austral-picto/refresh',
        [],
        900,
        Action::METHOD_POST,
        'dashboard.actions.cache_result.confirm',
      ));
    }
  }

  /**
   * module
   * The page module of the cache, found by its Admin; null when it is disabled.
   *
   * @return ModuleDefinition|null
   */
  private function module(): ?ModuleDefinition
  {
    foreach ($this->modules->all() as $definition)
    {
      if (CacheAdmin::class === $definition->getAdminId())
      {
        return $definition;
      }
    }

    return null;
  }
}
