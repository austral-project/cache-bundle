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
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;

/**
 * Minimal translated entity: the master of TestEntityTranslation.
 *
 * @implements TranslateMasterInterface<TestEntity>
 */
class TestTranslatedEntity extends TestEntity implements TranslateMasterInterface
{
  public function __get(string $name): mixed
  {
    return null;
  }

  public function __set(string $name, mixed $value): void
  {
  }

  public function createNewTranslateByLanguage(): TranslateChildInterface
  {
    return new TestEntityTranslation($this);
  }

  public function getTranslateClassname(): string
  {
    return TestEntityTranslation::class;
  }

  public function addTranslates(TranslateChildInterface $translate): self
  {
    return $this;
  }

  public function removeTranslates(TranslateChildInterface $translate): self
  {
    return $this;
  }

  public function getTranslates(): Collection
  {
    return new ArrayCollection();
  }

  public function removeAllTranslates(): self
  {
    return $this;
  }

  public function getLanguages(): array
  {
    return [];
  }

  public function getLanguageCurrent(): ?string
  {
    return null;
  }

  public function setCurrentLanguage(?string $value): self
  {
    return $this;
  }

  public function getTranslateValueByKey(TranslateChildInterface $translate, string $fieldKey): mixed
  {
    return null;
  }

  public function setTranslateValueByKey(TranslateChildInterface $translate, string $fieldKey, mixed $value = null): self
  {
    return $this;
  }

  public function getTranslatesByLanguage(): array
  {
    return [];
  }

  public function getTranslateReferent(): ?TranslateChildInterface
  {
    return null;
  }

  public function getTranslateByLanguage(string $langue): ?TranslateChildInterface
  {
    return null;
  }

  public function getTranslateCurrent(): ?TranslateChildInterface
  {
    return null;
  }

  public function addTranslateByLanguage(TranslateChildInterface $child): self
  {
    return $this;
  }
}
