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

use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;

/**
 * Minimal translation of TestTranslatedEntity.
 *
 * @implements TranslateChildInterface<TestEntity>
 */
class TestEntityTranslation extends TestEntity implements TranslateChildInterface
{
  /**
   * @param TranslateMasterInterface<TestEntity> $master
   */
  public function __construct(private TranslateMasterInterface $master, ?string $id = null)
  {
    parent::__construct($id);
  }

  public function setMaster(TranslateMasterInterface $master): self
  {
    $this->master = $master;

    return $this;
  }

  public function getMaster(): TranslateMasterInterface
  {
    return $this->master;
  }

  public function getLanguage(): ?string
  {
    return null;
  }

  public function setLanguage(?string $language): self
  {
    return $this;
  }

  public function setIsReferent(bool $isReferent): self
  {
    return $this;
  }

  public function getIsReferent(): bool
  {
    return false;
  }
}
