<?php

/**
 * This file is part of the package magicsunday/jsonmapper.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Test\Classes;

/**
 * Holds a union of an object type and an untyped array that can take the same payload.
 *
 * @author  Rico Sonntag <mail@ricosonntag.de>
 * @license https://opensource.org/licenses/MIT
 * @link    https://github.com/magicsunday/jsonmapper/
 */
final class UnknownKeyArrayHolder
{
    /**
     * Nested object or untyped array.
     *
     * @var UnknownKeyDetail|array<mixed>
     */
    public UnknownKeyDetail|array $d = [];
}
