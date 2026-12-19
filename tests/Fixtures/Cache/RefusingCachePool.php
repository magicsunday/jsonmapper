<?php

/**
 * This file is part of the package magicsunday/jsonmapper.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Test\Fixtures\Cache;

use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;

/**
 * A pool that refuses every key it is given, the way a PSR-6 implementation may for a key whose
 * shape it does not accept.
 */
final class RefusingCachePool implements CacheItemPoolInterface
{
    public function getItem(string $key): CacheItemInterface
    {
        throw new RefusedCacheKey($key);
    }

    /**
     * @param array<array-key, string> $keys
     *
     * @return iterable<string, CacheItemInterface>
     */
    public function getItems(array $keys = []): iterable
    {
        throw new RefusedCacheKey('');
    }

    public function hasItem(string $key): bool
    {
        throw new RefusedCacheKey($key);
    }

    public function clear(): bool
    {
        return true;
    }

    public function deleteItem(string $key): bool
    {
        throw new RefusedCacheKey($key);
    }

    /**
     * @param array<array-key, string> $keys
     */
    public function deleteItems(array $keys): bool
    {
        throw new RefusedCacheKey('');
    }

    public function save(CacheItemInterface $item): bool
    {
        throw new RefusedCacheKey($item->getKey());
    }

    public function saveDeferred(CacheItemInterface $item): bool
    {
        throw new RefusedCacheKey($item->getKey());
    }

    public function commit(): bool
    {
        return true;
    }
}
