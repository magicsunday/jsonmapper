<?php

/**
 * This file is part of the package magicsunday/jsonmapper.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Test\Fixtures\Cache;

use Exception;
use Psr\Cache\InvalidArgumentException as CacheInvalidArgumentException;

use function sprintf;

/**
 * The PSR-6 exception a pool raises for a key it will not accept.
 *
 * Extends the plain Exception, not SPL's InvalidArgumentException, on purpose: PSR-6 requires only
 * that the exception implement Psr\Cache\InvalidArgumentException, and a conforming pool need not
 * extend the SPL class. Extending it too would let the test pass even if TypeResolver caught the
 * SPL class rather than the PSR interface - so it would not pin that the PSR interface is honoured.
 */
final class RefusedCacheKey extends Exception implements CacheInvalidArgumentException
{
    public function __construct(string $key)
    {
        parent::__construct(sprintf('Refusing the key "%s".', $key));
    }
}
