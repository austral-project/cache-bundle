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

use Austral\AdminBundle\Event\PageAdminEvent;
use Austral\AdminBundle\Security\CsrfGuard;
use Austral\CacheBundle\Bridge\Admin\CacheAdmin;
use Austral\CacheBundle\Cache\CacheTag;
use Austral\CacheBundle\Cache\RenderCache;
use Austral\CacheBundle\Cache\ResultCache;
use Austral\CacheBundle\Inspector\CacheContents;
use Austral\CacheBundle\Inspector\CacheEntry;
use Austral\CacheBundle\Inspector\CacheInspector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * The page module of the caches: the entries of the pools by type (a limited list, a type chosen), and the clears in
 * POST with the CSRF token of the admin.
 */
#[CoversClass(CacheAdmin::class)]
final class CacheAdminTest extends TestCase
{
  use AdminTestTrait;

  private const string TOKEN = 'valid-token';

  private RenderCache $renderCache;

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->pools();
    $this->renderCache = $this->renderCache();
    $this->renderCache->get('component', 1, static fn (): string => '<p>1</p>');
    $this->renderCache->get('component', 2, static fn (): string => '<p>2</p>');
    $this->renderCache->get('menu', 'main', static fn (): string => '<nav></nav>');
    $this->resultPool->save($this->resultPool->getItem('austral_domain.enabled_domains')->set([['id' => 1]]));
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
   * testThePageListsTheEntriesOfThePoolsByType
   *
   * @return void
   */
  public function testThePageListsTheEntriesOfThePoolsByType(): void
  {
    $event = $this->call(Request::create('/austral-admin/cache'));

    self::assertSame(CacheAdmin::TEMPLATE, $event->getTemplate());
    $pools = $event->getVars()['pools'];
    self::assertSame([CacheInspector::RENDER, CacheInspector::RESULT], array_column($pools, 'name'));
    [$render, $result] = $pools;
    self::assertTrue($render['enabled']);
    self::assertInstanceOf(CacheContents::class, $render['contents']);
    self::assertSame(3, $render['contents']->getCount());
    self::assertSame('/austral-admin/cache?clear=render', $render['clear_url']);
    self::assertSame('/austral-admin/cache?clear=result', $result['clear_url']);
    self::assertSame(['component', 'menu'], array_column($render['groups'], 'name'));
    $component = $render['groups'][0];
    self::assertSame(2, $component['count']);
    self::assertSame('/austral-admin/cache?pool=render&type=component', $component['url']);
    self::assertSame('/austral-admin/cache?clear=type&type=component', $component['clear_url']);
    self::assertSame(['1', '2'], array_map(static fn (CacheEntry $entry): string => $entry->getId(), $component['entries']));
    self::assertNull($result['groups'][0]['clear_url'], 'The results are cleared by their pool only.');
    self::assertSame(['austral_domain'], array_column($result['groups'], 'name'));
    self::assertFalse($render['truncated']);
  }

  /**
   * testATypeChosenListsItsEntriesOnly
   *
   * @return void
   */
  public function testATypeChosenListsItsEntriesOnly(): void
  {
    $event = $this->call(Request::create('/austral-admin/cache', 'GET', ['pool' => 'render', 'type' => 'menu']));

    [$render, $result] = $event->getVars()['pools'];
    self::assertSame('menu', $render['type']);
    self::assertSame(3, $render['contents']?->getCount(), 'The pool is still counted.');
    self::assertSame([], $render['groups'][0]['entries'], 'The entries of the other types are not listed.');
    self::assertCount(1, $render['groups'][1]['entries']);
    self::assertNull($result['type']);

    $event = $this->call(Request::create('/austral-admin/cache', 'GET', ['pool' => 'render', 'type' => 'a.b']));
    self::assertNull($event->getVars()['pools'][0]['type'], 'A type is a part of a key without dot.');
  }

  /**
   * testAClearNeedsTheTokenOfTheAdmin
   *
   * @return void
   */
  public function testAClearNeedsTheTokenOfTheAdmin(): void
  {
    $this->expectException(AccessDeniedHttpException::class);

    $this->call($this->post(CacheAdmin::CLEAR_RESULT, 'wrong'));
  }

  /**
   * testAGetNeverClears
   *
   * @return void
   */
  public function testAGetNeverClears(): void
  {
    $this->call(Request::create('/austral-admin/cache', 'GET', ['clear' => 'render']));

    self::assertSame(3, $this->inspector()->inspect(CacheInspector::RENDER)?->getCount());
  }

  /**
   * testTheResultsAreCleared
   *
   * @return void
   */
  public function testTheResultsAreCleared(): void
  {
    $request = $this->post(CacheAdmin::CLEAR_RESULT);
    $request->headers->set('referer', 'http://localhost/austral-admin/');

    $response = $this->call($request)->getResponse();

    self::assertInstanceOf(RedirectResponse::class, $response);
    self::assertSame('http://localhost/austral-admin/', $response->getTargetUrl(), 'Back to the dashboard.');
    self::assertSame(0, $this->inspector()->inspect(CacheInspector::RESULT)?->getCount());
    self::assertSame(3, $this->inspector()->inspect(CacheInspector::RENDER)?->getCount());
    self::assertSame(['success' => ['cache.flash.cleared.result']], $this->flashes($request));
  }

  /**
   * testTheRendersOrATypeAreCleared
   *
   * @return void
   */
  public function testTheRendersOrATypeAreCleared(): void
  {
    $request = $this->post(CacheAdmin::CLEAR_TYPE, self::TOKEN, 'component');
    $this->call($request);

    $contents = $this->inspector()->inspect(CacheInspector::RENDER);
    self::assertSame(['component' => ['count' => 0, 'stale' => 2], 'menu' => ['count' => 1, 'stale' => 0]], $contents?->getGroups(), 'Invalidated by the tag of the type.');
    self::assertSame(['success' => ['cache.flash.cleared.type']], $this->flashes($request));

    $this->call($this->post(CacheAdmin::CLEAR_RENDER));
    self::assertSame(0, $this->inspector()->inspect(CacheInspector::RENDER)?->getCount());
    self::assertSame(1, $this->inspector()->inspect(CacheInspector::RESULT)?->getCount());
  }

  /**
   * testTheEntriesOfAnotherServiceInThePoolOfTheRenders
   * An entry kept in the pool of the renders by another service than RenderCache (the index of the URLs of seo-bundle,
   * tag austral_seo.index): listed by its type and cleared by its key.
   *
   * @return void
   */
  public function testTheEntriesOfAnotherServiceInThePoolOfTheRenders(): void
  {
    new TagAwareAdapter($this->renderPool)->get('austral_seo.index.fr', static function (ItemInterface $item): array {
      $item->tag(['austral_seo.index']);

      return ['/' => 1];
    });

    $render = $this->call(Request::create('/austral-admin/cache', 'GET', ['pool' => 'render', 'type' => 'austral_seo']))->getVars()['pools'][0];
    $seo = array_values(array_filter($render['groups'], static fn (array $group): bool => 'austral_seo' === $group['name']))[0];
    self::assertSame(['austral_seo.index.fr'], array_map(static fn (CacheEntry $entry): string => $entry->getKey(), $seo['entries']));

    $request = $this->post(CacheAdmin::CLEAR_TYPE, self::TOKEN, 'austral_seo');
    $this->call($request);
    self::assertArrayNotHasKey('austral_seo', $this->inspector()->inspect(CacheInspector::RENDER)?->getGroups() ?? []);
    self::assertSame(['success' => ['cache.flash.cleared.type']], $this->flashes($request));
    self::assertSame(3, $this->inspector()->inspect(CacheInspector::RENDER)?->getCount(), 'The renders are kept.');
  }

  /**
   * testAnUnknownOperationIsRefused
   *
   * @return void
   */
  public function testAnUnknownOperationIsRefused(): void
  {
    $this->expectException(BadRequestHttpException::class);

    $this->call($this->post(CacheAdmin::CLEAR_TYPE, self::TOKEN, CacheTag::forRender('component')));
  }

  /**
   * testADisabledCacheSaysIt
   *
   * @return void
   */
  public function testADisabledCacheSaysIt(): void
  {
    $request = $this->post(CacheAdmin::CLEAR_RENDER);
    $admin = new CacheAdmin(new CacheInspector(), new RenderCache(null, 0), new ResultCache(null, 0), $this->csrf(), $this->urls());

    $admin->index(new PageAdminEvent($this->module(), $request, 'index'));

    self::assertSame(['error' => ['cache.flash.disabled']], $this->flashes($request));
    $event = new PageAdminEvent($this->module(), Request::create('/austral-admin/cache'), 'index');
    $admin->index($event);
    self::assertNull($event->getVars()['pools'][0]['contents'], 'A pool that cannot be read.');
    self::assertFalse($event->getVars()['pools'][0]['enabled']);
  }

  /**
   * call
   *
   * @param Request $request
   *
   * @return PageAdminEvent
   */
  private function call(Request $request): PageAdminEvent
  {
    $event = new PageAdminEvent($this->module(), $request, 'index');
    new CacheAdmin($this->inspector(), $this->renderCache, new ResultCache($this->resultPool, 0), $this->csrf(), $this->urls())->index($event);

    return $event;
  }

  /**
   * post
   *
   * @param string      $operation
   * @param string      $token
   * @param string|null $type
   *
   * @return Request
   */
  private function post(string $operation, string $token = self::TOKEN, ?string $type = null): Request
  {
    $query = http_build_query([CacheAdmin::CLEAR => $operation] + (null !== $type ? [CacheAdmin::TYPE => $type] : []));
    $request = Request::create('/austral-admin/cache?'.$query, 'POST', [CsrfGuard::FIELD => $token]);
    $request->setSession(new Session(new MockArraySessionStorage()));

    return $request;
  }

  /**
   * flashes
   *
   * @param Request $request
   *
   * @return array<mixed>
   */
  private function flashes(Request $request): array
  {
    $session = $request->getSession();
    \assert($session instanceof Session);

    return $session->getFlashBag()->all();
  }

  /**
   * csrf
   *
   * @return CsrfGuard
   */
  private function csrf(): CsrfGuard
  {
    $manager = $this->createStub(CsrfTokenManagerInterface::class);
    $manager->method('isTokenValid')->willReturnCallback(static fn (CsrfToken $token): bool => CsrfGuard::TOKEN_ID === $token->getId() && self::TOKEN === $token->getValue());

    return new CsrfGuard($manager);
  }
}
