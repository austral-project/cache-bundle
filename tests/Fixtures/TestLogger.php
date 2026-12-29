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

use Psr\Log\AbstractLogger;

/**
 * A logger that keeps its messages.
 */
final class TestLogger extends AbstractLogger
{
  /**
   * @var list<array{level: mixed, message: string, context: array<mixed>}>
   */
  public array $records = [];

  /**
   * {@inheritDoc}
   *
   * @param array<mixed> $context
   */
  public function log($level, string|\Stringable $message, array $context = []): void
  {
    $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
  }
}
