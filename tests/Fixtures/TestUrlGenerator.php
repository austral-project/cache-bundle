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

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;

/**
 * The router of the admin for AdminUrlGenerator: the module "cache" at /austral-admin/cache, the dashboard at
 * /austral-admin/, the other parameters in the query.
 */
final class TestUrlGenerator implements UrlGeneratorInterface
{
  private RequestContext $context;

  /**
   * TestUrlGenerator constructor
   */
  public function __construct()
  {
    $this->context = new RequestContext();
  }

  /**
   * generate
   *
   * @param string               $name
   * @param array<string, mixed> $parameters
   * @param int                  $referenceType
   *
   * @return string
   */
  public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
  {
    $path = 'austral_admin_index' === $name ? '/austral-admin/' : '/austral-admin/cache';

    return $path.([] !== $parameters ? '?'.http_build_query($parameters) : '');
  }

  /**
   * {@inheritDoc}
   */
  public function setContext(RequestContext $context): void
  {
    $this->context = $context;
  }

  /**
   * {@inheritDoc}
   */
  public function getContext(): RequestContext
  {
    return $this->context;
  }
}
