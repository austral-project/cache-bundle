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

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\PageAdminEvent;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\CsrfGuard;
use Austral\CacheBundle\Cache\CacheTag;
use Austral\CacheBundle\Cache\RenderCache;
use Austral\CacheBundle\Cache\ResultCache;
use Austral\CacheBundle\Inspector\CacheEntry;
use Austral\CacheBundle\Inspector\CacheInspector;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Austral Cache Admin.
 *
 * Page module "cache" (its role gives the right to see and to clear the caches): the entries of the two pools of
 * cache-bundle read by CacheInspector, the renders by type (the name of the render: content_block_block,
 * content_block_tree...) and the results by group, with their id, their expiration and their size. The list is
 * limited (LIMIT entries by pool, the first ones by key); a type chosen (?pool=render&type=<name>) lists its entries
 * only. A pool that cannot be read (adapter "pool", cache disabled) says it.
 *
 * The same page clears the caches, by a POST with the CSRF token of the admin (CsrfGuard) and the query parameter
 * "clear" (the buttons of the page and the action of the dashboard):
 * - result: the pool of the results (ResultCache::clear());
 * - render: the pool of the renders (RenderCache::clear());
 * - type: the renders of a type, in every context (RenderCache::invalidate(), query parameter "type").
 * Then back to the page it comes from (AdminUrlGenerator::back(): this page, the dashboard) with a message. A GET
 * never clears anything.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class CacheAdmin extends Admin
{
  public const string TEMPLATE = '@AustralCache/admin/cache.html.twig';

  /**
   * Entries listed by pool.
   */
  public const int LIMIT = 100;

  /**
   * Query parameter of the operation of a POST.
   */
  public const string CLEAR = 'clear';
  public const string CLEAR_RESULT = 'result';
  public const string CLEAR_RENDER = 'render';
  public const string CLEAR_TYPE = 'type';

  /**
   * Query parameters of the list of a type.
   */
  public const string POOL = 'pool';
  public const string TYPE = 'type';

  /**
   * CacheAdmin constructor
   *
   * @param CacheInspector    $inspector
   * @param RenderCache       $renderCache
   * @param ResultCache       $resultCache
   * @param CsrfGuard         $csrf
   * @param AdminUrlGenerator $urls
   */
  public function __construct(
    private readonly CacheInspector $inspector,
    private readonly RenderCache $renderCache,
    private readonly ResultCache $resultCache,
    private readonly CsrfGuard $csrf,
    private readonly AdminUrlGenerator $urls,
  ) {
  }

  /**
   * isType
   * A name of a type of render or of a group of results: a part of a key, without dot.
   *
   * @param mixed $type
   *
   * @return bool
   */
  public static function isType(mixed $type): bool
  {
    return \is_string($type) && '' !== $type && \strlen($type) <= 255 && !str_contains($type, '.');
  }

  /**
   * index
   * The page (GET), or a clear (POST).
   *
   * @param PageAdminEvent $event
   *
   * @return void
   *
   * @throws BadRequestHttpException for a POST without a known operation
   */
  public function index(PageAdminEvent $event): void
  {
    $request = $event->getRequest();
    if ($request->isMethod('POST'))
    {
      $this->csrf->check($request);
      $this->clear($request);
      // Back to the page it comes from (this page, the dashboard), else the dashboard
      $event->setResponse(new RedirectResponse($this->urls->back($request)));

      return;
    }

    $module = $event->getModule();
    $chosenPool = $request->query->get(self::POOL);
    $chosenType = $request->query->get(self::TYPE);
    $chosenType = \in_array($chosenPool, [CacheInspector::RENDER, CacheInspector::RESULT], true) && self::isType($chosenType) ? $chosenType : null;
    $pools = [];
    foreach ([CacheInspector::RENDER, CacheInspector::RESULT] as $pool)
    {
      $type = $pool === $chosenPool ? $chosenType : null;
      $contents = $this->inspector->inspect($pool, [], null === $type ? self::LIMIT : 0);
      $listed = null === $type || null === $contents ? $contents : $this->inspector->inspect($pool, $this->prefixes($pool, $type), self::LIMIT);
      $groups = [];
      foreach ($contents?->getGroups() ?? [] as $name => $group)
      {
        $groups[] = $group + [
          'name' => $name,
          'url' => $this->urls->module($module, ModuleAction::LIST, [self::POOL => $pool, self::TYPE => $name]),
          // A type of render is cleared by its tag, the results by the whole pool
          'clear_url' => CacheInspector::RENDER === $pool ? $this->urls->module($module, ModuleAction::LIST, [self::CLEAR => self::CLEAR_TYPE, self::TYPE => $name]) : null,
          'entries' => array_values(array_filter($listed?->getEntries() ?? [], static fn (CacheEntry $entry): bool => $entry->getGroup() === $name)),
        ];
      }
      $pools[] = [
        'name' => $pool,
        'enabled' => CacheInspector::RENDER === $pool ? $this->renderCache->isEnabled() : $this->resultCache->isEnabled(),
        'contents' => $contents,
        'groups' => $groups,
        'listed' => \count($listed?->getEntries() ?? []),
        'truncated' => $listed?->isTruncated() ?? false,
        'type' => $type,
        'all_url' => $this->urls->module($module),
        'clear_url' => $this->urls->module($module, ModuleAction::LIST, [self::CLEAR => CacheInspector::RENDER === $pool ? self::CLEAR_RENDER : self::CLEAR_RESULT]),
      ];
    }
    $event->setTemplate(self::TEMPLATE)->addVars(['pools' => $pools, 'limit' => self::LIMIT]);
  }

  /**
   * prefixes
   * The beginnings of the keys of a type: the renders of a name (RenderCache::key()) and the entries that other services
   * keep in the pool of the renders under this name (the index of the URLs of seo-bundle: austral_seo.index...), the
   * results of a group.
   *
   * @param string $pool
   * @param string $type
   *
   * @return list<string>
   */
  private function prefixes(string $pool, string $type): array
  {
    $prefixes = [CacheTag::sanitize($type).'.'];
    if (CacheInspector::RENDER === $pool)
    {
      array_unshift($prefixes, CacheTag::forRender($type).'.');
    }

    return $prefixes;
  }

  /**
   * clear
   * The operation of a POST, then its message.
   *
   * @param Request $request
   *
   * @return void
   *
   * @throws BadRequestHttpException for an unknown operation, or a type that is not valid
   */
  private function clear(Request $request): void
  {
    $operation = $request->query->get(self::CLEAR);
    $type = $request->query->get(self::TYPE);
    if (self::CLEAR_RESULT === $operation)
    {
      $enabled = $this->resultCache->isEnabled();
      $done = $this->resultCache->clear();
    }
    elseif (self::CLEAR_RENDER === $operation)
    {
      $enabled = $this->renderCache->isEnabled();
      $done = $this->renderCache->clear();
    }
    elseif (self::CLEAR_TYPE === $operation && self::isType($type))
    {
      $enabled = $this->renderCache->isEnabled();
      // The renders of the name by their tag, the other entries of the type (without tag of render) by their keys
      $done = $this->renderCache->invalidate($type);
      $others = $this->inspector->inspect(CacheInspector::RENDER, [CacheTag::sanitize($type).'.'], \PHP_INT_MAX);
      $keys = array_map(static fn (CacheEntry $entry): string => $entry->getKey(), $others?->getEntries() ?? []);
      $done = $this->renderCache->delete($keys) && $done;
    }
    else
    {
      throw new BadRequestHttpException('Unknown operation on the cache.');
    }
    if (!$enabled)
    {
      FormPage::flash($request, 'error', 'cache.flash.disabled');
    }
    else
    {
      FormPage::flash($request, $done ? 'success' : 'error', $done ? "cache.flash.cleared.{$operation}" : 'cache.flash.failed');
    }
  }
}
