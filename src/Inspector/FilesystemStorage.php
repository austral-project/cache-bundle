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

namespace Austral\CacheBundle\Inspector;

/**
 * Austral Filesystem Storage.
 *
 * The files of a pool of the adapter "filesystem" (FilesystemAdapter of symfony/cache): the directory of the pool is
 * the directory of the adapter followed by its namespace ("@" without namespace), its files are two levels below it.
 * A file holds the expiration (a timestamp, 0 for none) on its first line, the key of the entry (the namespace is the
 * one of the directory) encoded by rawurlencode() on the second one, then the value. Only the first two lines are read
 * by keys().
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FilesystemStorage implements CacheStorageInterface
{
  /**
   * FilesystemStorage constructor
   *
   * @param string $directory Directory of the adapter (e.g. %kernel.cache_dir%/pools/app)
   * @param string $namespace Namespace of the pool (set by the CachePoolPass of symfony/cache)
   */
  public function __construct(
    private readonly string $directory,
    private readonly string $namespace,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function isAvailable(): bool
  {
    return true;
  }

  /**
   * {@inheritDoc}
   */
  public function keys(): iterable
  {
    $directory = $this->poolDirectory();
    if (!is_dir($directory))
    {
      return;
    }
    $now = time();
    foreach ($this->files($directory) as $file)
    {
      $handle = @fopen($file, 'r');
      if (false === $handle)
      {
        continue;
      }
      $expiresAt = (int) fgets($handle);
      $id = fgets($handle);
      fclose($handle);
      if (false === $id || ($expiresAt > 0 && $now >= $expiresAt))
      {
        continue;
      }
      $key = $this->key(rawurldecode(rtrim($id)));
      if (null !== $key)
      {
        yield $key => $file;
      }
    }
  }

  /**
   * {@inheritDoc}
   */
  public function fetch(array $locators): array
  {
    $now = time();
    $values = [];
    foreach ($locators as $key => $file)
    {
      $content = @file_get_contents($file);
      if (false === $content)
      {
        continue;
      }
      $parts = explode("\n", $content, 3);
      if (3 !== \count($parts) || $this->key(rawurldecode($parts[1])) !== $key)
      {
        continue;
      }
      $expiresAt = (int) $parts[0];
      if ($expiresAt > 0 && $now >= $expiresAt)
      {
        continue;
      }
      $values[$key] = ['value' => $parts[2], 'expiresAt' => $expiresAt > 0 ? $expiresAt : null];
    }

    return $values;
  }

  /**
   * poolDirectory
   * The directory of the files of the pool, as FilesystemAdapter builds it.
   *
   * @return string
   */
  private function poolDirectory(): string
  {
    return rtrim($this->directory, '/\\').\DIRECTORY_SEPARATOR.('' !== $this->namespace ? $this->namespace : '@');
  }

  /**
   * files
   * The files of the entries, two levels below the directory of the pool (the temporary files of a write are at its
   * root: left out).
   *
   * @param string $directory
   *
   * @return iterable<string>
   */
  private function files(string $directory): iterable
  {
    foreach (scandir($directory) ?: [] as $first)
    {
      if ('.' === $first || '..' === $first || !is_dir($level = $directory.\DIRECTORY_SEPARATOR.$first))
      {
        continue;
      }
      foreach (scandir($level) ?: [] as $second)
      {
        if ('.' === $second || '..' === $second || !is_dir($files = $level.\DIRECTORY_SEPARATOR.$second))
        {
          continue;
        }
        foreach (scandir($files) ?: [] as $name)
        {
          if (is_file($file = $files.\DIRECTORY_SEPARATOR.$name))
          {
            yield $file;
          }
        }
      }
    }
  }

  /**
   * key
   * The key of an id of the adapter: FilesystemAdapter keeps its namespace in its directory, its ids are the keys;
   * null for the version of the namespace of an adapter with versioning (":<namespace>"), not an entry.
   *
   * @param string $id
   *
   * @return string|null
   */
  private function key(string $id): ?string
  {
    return '' === $id || str_starts_with($id, ':') ? null : $id;
  }
}
