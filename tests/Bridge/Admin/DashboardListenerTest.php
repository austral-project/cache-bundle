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

use Austral\AdminBundle\Dashboard\Action;
use Austral\AdminBundle\Event\DashboardEvent;
use Austral\CacheBundle\Bridge\Admin\DashboardListener;
use Austral\CacheBundle\Cache\ResultCache;
use Austral\CacheBundle\Inspector\CacheInspector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The tile "cache" (the entries of the renders and of the results) and the action "Clear the cache of the results"
 * of the dashboard, for the users who can open the module of the caches.
 */
#[CoversClass(DashboardListener::class)]
final class DashboardListenerTest extends TestCase
{
  use AdminTestTrait;

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->pools();
    $renderCache = $this->renderCache();
    $renderCache->get('component', 1, static fn (): string => '<p>1</p>');
    $renderCache->get('component', 2, static fn (): string => '<p>2</p>');
    $this->resultPool->save($this->resultPool->getItem('austral_domain.enabled_domains')->set([]));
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
   * testTheTileAndTheActionOfTheCaches
   *
   * @return void
   */
  public function testTheTileAndTheActionOfTheCaches(): void
  {
    $event = $this->dashboard(['ROLE_CACHE']);

    $tiles = $event->getTiles();
    self::assertCount(1, $tiles);
    self::assertSame(DashboardListener::TILE, $tiles[0]->getKeyname());
    self::assertSame('2 · 1', $tiles[0]->getValue(), 'The renders, then the results.');
    self::assertSame('/austral-admin/cache', $tiles[0]->getUrl());
    $actions = $event->getActions();
    self::assertCount(1, $actions);
    self::assertSame(DashboardListener::ACTION, $actions[0]->getKeyname());
    self::assertSame(Action::METHOD_POST, $actions[0]->getMethod());
    self::assertSame('/austral-admin/cache?clear=result', $actions[0]->getUrl());
    self::assertSame('dashboard.actions.cache_result.confirm', $actions[0]->getConfirm());
  }

  /**
   * testNothingWithoutTheRoleOfTheModule
   *
   * @return void
   */
  public function testNothingWithoutTheRoleOfTheModule(): void
  {
    $event = $this->dashboard(['ROLE_ADMIN_ACCESS']);

    self::assertSame([], $event->getTiles());
    self::assertSame([], $event->getActions());
  }

  /**
   * testNothingWhenTheModuleIsDisabled
   *
   * @return void
   */
  public function testNothingWhenTheModuleIsDisabled(): void
  {
    $event = new DashboardEvent(Request::create('/austral-admin/'));
    new DashboardListener($this->registry(false), $this->access(['ROLE_CACHE']), $this->urls(), $this->inspector(), new ResultCache($this->resultPool, 0))->dashboard($event);

    self::assertSame([], $event->getTiles());
    self::assertSame([], $event->getActions());
  }

  /**
   * testPoolsThatCannotBeReadGiveNoTile
   *
   * @return void
   */
  public function testPoolsThatCannotBeReadGiveNoTile(): void
  {
    $event = new DashboardEvent(Request::create('/austral-admin/'));
    new DashboardListener($this->registry(), $this->access(['ROLE_CACHE']), $this->urls(), new CacheInspector(), new ResultCache(null, 0))->dashboard($event);

    self::assertSame([], $event->getTiles());
    self::assertSame([], $event->getActions(), 'No action without the cache of the results.');
  }

  /**
   * dashboard
   *
   * @param list<string> $roles
   *
   * @return DashboardEvent
   */
  private function dashboard(array $roles): DashboardEvent
  {
    $event = new DashboardEvent(Request::create('/austral-admin/'));
    new DashboardListener($this->registry(), $this->access($roles), $this->urls(), $this->inspector(), new ResultCache($this->resultPool, 0))->dashboard($event);

    return $event;
  }
}
